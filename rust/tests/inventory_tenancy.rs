use app::actions::inventory;
use app::jobs::RefreshInventorySummary;
use app::models::{InventoryProduct, Tenant, User};
use laravel::db;
use laravel::model::create;
use laravel::queue;
use laravel::testing::prelude::*;
use std::collections::BTreeMap;
use std::sync::{Arc, Mutex};
use std::time::{Duration, Instant};

async fn user_for(tenant: &Tenant, email: &str) -> laravel::Result<User> {
    create!(User {
        tenant_id: Some(tenant.id),
        name: "Inventory User",
        email,
        email_verified_at: None,
        password: "password",
        remember_token: None,
    })
    .await
}

async fn product_for(tenant: &Tenant, sku: &str, quantity: i64) -> laravel::Result<InventoryProduct> {
    create!(InventoryProduct {
        tenant_id: tenant.id,
        sku,
        name: sku,
        quantity,
    })
    .await
}

#[laravel::test]
async fn authenticated_users_only_see_inventory_for_their_tenant(app: Application) -> laravel::Result<()> {
    let tenant_a = Tenant::factory().create().await?;
    let tenant_b = Tenant::factory().create().await?;
    let user = user_for(&tenant_a, "tenant-a@example.com").await?;
    product_for(&tenant_a, "A-1", 4).await?;
    product_for(&tenant_b, "B-1", 9).await?;

    app.get("/app/inventory/products")
        .acting_as(&user)
        .await
        .assert_ok()
        .assert_json_fragment(json!({ "sku": "A-1" }))
        .assert_json_missing(json!({ "sku": "B-1" }));

    Ok(())
}

#[laravel::test]
async fn guests_cannot_read_inventory(app: Application) {
    app.get("/app/inventory/products")
        .header("accept", "application/json")
        .await
        .assert_unauthorized();
}

#[laravel::test]
async fn users_can_sign_in_and_open_their_inventory(app: Application) -> laravel::Result<()> {
    let tenant = Tenant::factory().create().await?;
    user_for(&tenant, "login@example.com").await?;
    product_for(&tenant, "LOGIN-1", 1).await?;

    app.post("/login")
        .form([("email", "login@example.com"), ("password", "password")])
        .follow_redirects()
        .await
        .assert_ok()
        .assert_json_fragment(json!({ "sku": "LOGIN-1" }));

    Ok(())
}

#[laravel::test]
async fn users_can_adjust_stock_and_record_the_change(app: Application) -> laravel::Result<()> {
    let tenant = Tenant::factory().create().await?;
    let user = user_for(&tenant, "adjust@example.com").await?;
    let product = product_for(&tenant, "ADJUST-1", 8).await?;

    app.post(format!("/app/inventory/products/{}/adjustments", product.id))
        .acting_as(&user)
        .json(json!({ "quantity_delta": -3, "reason": "Cycle count", "idempotency_key": "cycle-count-1" }))
        .await
        .assert_ok()
        .assert_json_fragment(json!({
            "tenant_id": tenant.id,
            "inventory_product_id": product.id,
            "user_id": user.id,
            "quantity_delta": -3,
            "quantity_before": 8,
            "quantity_after": 5,
            "reason": "Cycle count",
            "idempotency_key": "cycle-count-1",
        }));

    let updated = InventoryProduct::find_or_fail(product.id).await?;
    assert_eq!(updated.quantity, 5);
    app.assert_database_count("inventory_adjustments", 1).await;

    Ok(())
}

#[laravel::test]
async fn retrying_an_adjustment_with_the_same_key_does_not_change_stock_twice(app: Application) -> laravel::Result<()> {
    let tenant = Tenant::factory().create().await?;
    let user = user_for(&tenant, "retry-adjust@example.com").await?;
    let product = product_for(&tenant, "RETRY-1", 8).await?;
    let path = format!("/app/inventory/products/{}/adjustments", product.id);
    let payload = json!({
        "quantity_delta": -3,
        "reason": "Cycle count",
        "idempotency_key": "retry-adjustment-1",
    });

    app.post(&path).acting_as(&user).json(payload.clone()).await.assert_ok();
    app.post(&path).acting_as(&user).json(payload).await.assert_ok();

    let updated = InventoryProduct::find_or_fail(product.id).await?;
    assert_eq!(updated.quantity, 5);
    app.assert_database_count("inventory_adjustments", 1).await;

    Ok(())
}

#[laravel::test]
async fn concurrent_retries_with_the_same_key_apply_once(app: Application) -> laravel::Result<()> {
    let tenant = Tenant::factory().create().await?;
    let user = user_for(&tenant, "concurrent-retry@example.com").await?;
    let product = product_for(&tenant, "CONCURRENT-RETRY-1", 8).await?;

    let (first, second) = tokio::join!(
        inventory::adjust(
            tenant.id,
            user.id,
            product.id,
            -3,
            "Cycle count".to_owned(),
            "same-retry".to_owned()
        ),
        inventory::adjust(
            tenant.id,
            user.id,
            product.id,
            -3,
            "Cycle count".to_owned(),
            "same-retry".to_owned()
        ),
    );

    assert!(first.is_ok());
    assert!(second.is_ok());
    let updated = InventoryProduct::find_or_fail(product.id).await?;
    assert_eq!(updated.quantity, 5);
    app.assert_database_count("inventory_adjustments", 1).await;

    Ok(())
}

#[laravel::test]
async fn an_idempotency_key_cannot_be_reused_for_a_different_adjustment(app: Application) -> laravel::Result<()> {
    let tenant = Tenant::factory().create().await?;
    let user = user_for(&tenant, "key-conflict@example.com").await?;
    let product = product_for(&tenant, "KEY-CONFLICT-1", 8).await?;
    let path = format!("/app/inventory/products/{}/adjustments", product.id);

    app.post(&path)
        .acting_as(&user)
        .json(json!({ "quantity_delta": -3, "reason": "Cycle count", "idempotency_key": "same-key" }))
        .await
        .assert_ok();
    app.post(&path)
        .acting_as(&user)
        .json(json!({ "quantity_delta": -2, "reason": "Cycle count", "idempotency_key": "same-key" }))
        .await
        .assert_status(409);

    let updated = InventoryProduct::find_or_fail(product.id).await?;
    assert_eq!(updated.quantity, 5);
    app.assert_database_count("inventory_adjustments", 1).await;

    Ok(())
}

#[laravel::test]
async fn users_cannot_adjust_another_tenants_product(app: Application) -> laravel::Result<()> {
    let tenant_a = Tenant::factory().create().await?;
    let tenant_b = Tenant::factory().create().await?;
    let user = user_for(&tenant_a, "cross-adjust@example.com").await?;
    let product = product_for(&tenant_b, "OTHER-1", 8).await?;

    app.post(format!("/app/inventory/products/{}/adjustments", product.id))
        .acting_as(&user)
        .json(json!({ "quantity_delta": -2, "reason": "Cycle count", "idempotency_key": "other-tenant" }))
        .await
        .assert_not_found();

    let unchanged = InventoryProduct::find_or_fail(product.id).await?;
    assert_eq!(unchanged.quantity, 8);
    app.assert_database_count("inventory_adjustments", 0).await;

    Ok(())
}

#[laravel::test]
async fn adjustments_cannot_make_stock_negative(app: Application) -> laravel::Result<()> {
    let tenant = Tenant::factory().create().await?;
    let user = user_for(&tenant, "negative-adjust@example.com").await?;
    let product = product_for(&tenant, "NEGATIVE-1", 2).await?;

    app.post(format!("/app/inventory/products/{}/adjustments", product.id))
        .acting_as(&user)
        .json(json!({ "quantity_delta": -3, "reason": "Cycle count", "idempotency_key": "negative-1" }))
        .await
        .assert_unprocessable();

    let unchanged = InventoryProduct::find_or_fail(product.id).await?;
    assert_eq!(unchanged.quantity, 2);
    app.assert_database_count("inventory_adjustments", 0).await;

    Ok(())
}

#[laravel::test]
async fn concurrent_decrements_cannot_oversell_stock(app: Application) -> laravel::Result<()> {
    let tenant = Tenant::factory().create().await?;
    let user = user_for(&tenant, "concurrent-adjust@example.com").await?;
    let product = product_for(&tenant, "CONCURRENT-1", 5).await?;

    let (first, second) = tokio::join!(
        inventory::adjust(
            tenant.id,
            user.id,
            product.id,
            -4,
            "Sale A".to_owned(),
            "sale-a".to_owned()
        ),
        inventory::adjust(
            tenant.id,
            user.id,
            product.id,
            -4,
            "Sale B".to_owned(),
            "sale-b".to_owned()
        ),
    );

    assert_ne!(first.is_ok(), second.is_ok());
    let updated = InventoryProduct::find_or_fail(product.id).await?;
    assert_eq!(updated.quantity, 1);
    app.assert_database_count("inventory_adjustments", 1).await;

    Ok(())
}

#[tokio::test]
#[ignore = "synthetic 500-tenant Inventory action benchmark"]
async fn synthetic_500_tenant_inventory_adjustment_benchmark() -> laravel::Result<()> {
    let application = app::configure().create();
    let profile_queries = std::env::var_os("FT_PROFILE_DB_QUERIES").is_some();
    let queries = Arc::new(Mutex::new(Vec::new()));

    application
        .scope(async || -> laravel::Result<()> {
            if profile_queries {
                let query_sink = Arc::clone(&queries);
                laravel::db::listen(move |query| {
                    let elapsed: Duration = query.elapsed.into();
                    query_sink.lock().unwrap().push((query.sql.clone(), elapsed));
                });
            }

            let mut operations = Vec::with_capacity(500);

            for tenant_index in 0..500 {
                let tenant = Tenant::query()
                    .filter(Tenant::name.eq(format!("Benchmark Tenant {tenant_index}")))
                    .first_or_fail()
                    .await?;
                let user = User::query()
                    .filter(User::email.eq(format!("benchmark-{tenant_index}@example.com")))
                    .first_or_fail()
                    .await?;
                let product = InventoryProduct::query()
                    .filter(InventoryProduct::tenant_id.eq(tenant.id))
                    .filter(InventoryProduct::sku.eq(format!("BENCH-{tenant_index}")))
                    .first_or_fail()
                    .await?;
                operations.push((tenant.id, user.id, product.id));
            }

            if profile_queries {
                queries.lock().unwrap().clear();
            }
            let started = Instant::now();
            let mut latencies = Vec::with_capacity(500);

            for (tenant_id, user_id, product_id) in operations {
                let request_started = Instant::now();
                let outcome = inventory::adjust(
                    tenant_id,
                    user_id,
                    product_id,
                    -1,
                    "Synthetic benchmark".to_owned(),
                    format!("bench-{tenant_id}-{product_id}"),
                )
                .await;
                let latency = request_started.elapsed();
                assert!(outcome.is_ok());
                latencies.push(latency);
            }

            let elapsed = started.elapsed();
            latencies.sort();
            let p50 = latencies[latencies.len() / 2].as_secs_f64() * 1000.0;
            let p95 = latencies[latencies.len() * 95 / 100].as_secs_f64() * 1000.0;
            let throughput = latencies.len() as f64 / elapsed.as_secs_f64();
            if profile_queries {
                let query_data = queries.lock().unwrap();
                let database_elapsed: Duration = query_data.iter().map(|(_, elapsed)| *elapsed).sum();
                let query_count = query_data.len();
                let database_share = database_elapsed.as_secs_f64() / elapsed.as_secs_f64() * 100.0;
                let mut query_groups = [
                    ("select", 0, Duration::ZERO),
                    ("update", 0, Duration::ZERO),
                    ("insert", 0, Duration::ZERO),
                    ("begin", 0, Duration::ZERO),
                    ("commit", 0, Duration::ZERO),
                    ("other", 0, Duration::ZERO),
                ];

                for (sql, query_elapsed) in query_data.iter() {
                    let normalized = sql.trim_start().to_ascii_uppercase();
                    let group_index = if normalized.starts_with("SELECT") {
                        0
                    } else if normalized.starts_with("UPDATE") {
                        1
                    } else if normalized.starts_with("INSERT") {
                        2
                    } else if normalized.starts_with("BEGIN") || normalized.starts_with("START") {
                        3
                    } else if normalized.starts_with("COMMIT") {
                        4
                    } else {
                        5
                    };

                    query_groups[group_index].1 += 1;
                    query_groups[group_index].2 += *query_elapsed;
                }

                println!(
                    "db_queries={} db_elapsed_ms={:.2} db_time_share_percent={:.1}",
                    query_count,
                    database_elapsed.as_secs_f64() * 1000.0,
                    database_share
                );

                for (name, count, duration) in query_groups {
                    println!(
                        "db_{name}_queries={count} db_{name}_elapsed_ms={:.2}",
                        duration.as_secs_f64() * 1000.0
                    );
                }

                let mut statement_groups = BTreeMap::new();

                for (sql, query_elapsed) in query_data.iter() {
                    let entry = statement_groups.entry(sql.clone()).or_insert((0, Duration::ZERO));
                    entry.0 += 1;
                    entry.1 += *query_elapsed;
                }

                for (sql, (count, duration)) in statement_groups {
                    println!(
                        "db_statement_count={count} db_statement_elapsed_ms={:.2} sql={sql}",
                        duration.as_secs_f64() * 1000.0
                    );
                }
            }

            println!(
                "tenants=500 operations={} elapsed_ms={:.2} throughput_ops_per_second={:.2} p50_ms={:.2} p95_ms={:.2}",
                latencies.len(),
                elapsed.as_secs_f64() * 1000.0,
                throughput,
                p50,
                p95
            );

            Ok(())
        })
        .await
}

#[tokio::test]
#[ignore = "synthetic 500-tenant raw query benchmark"]
async fn synthetic_500_tenant_raw_query_inventory_adjustment_benchmark() -> laravel::Result<()> {
    let application = app::configure().create();
    let profile_queries = std::env::var_os("FT_PROFILE_DB_QUERIES").is_some();
    let queries = Arc::new(Mutex::new(Vec::new()));

    application
        .scope(async || -> laravel::Result<()> {
            if profile_queries {
                let query_sink = Arc::clone(&queries);
                db::listen(move |query| {
                    let elapsed: Duration = query.elapsed.into();
                    query_sink.lock().unwrap().push(elapsed);
                });
            }

            let mut operations = Vec::with_capacity(500);

            for tenant_index in 0..500 {
                let tenant = Tenant::query()
                    .filter(Tenant::name.eq(format!("Benchmark Tenant {tenant_index}")))
                    .first_or_fail()
                    .await?;
                let user = User::query()
                    .filter(User::email.eq(format!("benchmark-{tenant_index}@example.com")))
                    .first_or_fail()
                    .await?;
                let product = InventoryProduct::query()
                    .filter(InventoryProduct::tenant_id.eq(tenant.id))
                    .filter(InventoryProduct::sku.eq(format!("BENCH-{tenant_index}")))
                    .first_or_fail()
                    .await?;
                operations.push((tenant.id, user.id, product.id));
            }

            if profile_queries {
                queries.lock().unwrap().clear();
            }
            let started = Instant::now();
            let mut latencies = Vec::with_capacity(500);

            for (tenant_id, user_id, product_id) in operations {
                let request_started = Instant::now();
                let quantity_delta = -1;
                let reason = "Synthetic benchmark".to_owned();
                let idempotency_key = format!("bench-{tenant_id}-{product_id}");
                let result = db::transaction(async |tx| {
                    let quantity_before = db::query!(
                        tx,
                        "SELECT quantity FROM inventory_products WHERE tenant_id = {tenant_id} AND id = {product_id} FOR UPDATE"
                    )
                    .scalar::<i64>()
                    .await?
                    .ok_or_else(|| laravel::abort(404))?;
                    let existing = db::query!(
                        tx,
                        "SELECT quantity_delta, reason FROM inventory_adjustments WHERE tenant_id = {tenant_id} AND inventory_product_id = {product_id} AND idempotency_key = {idempotency_key} LIMIT 1"
                    )
                    .select_one_as::<BenchmarkAdjustmentKey>()
                    .await?;

                    if let Some(existing) = existing {
                        if existing.quantity_delta != quantity_delta || existing.reason != reason {
                            return Err(laravel::abort(409));
                        }

                        return Ok(());
                    }

                    let quantity_after = quantity_before + quantity_delta;

                    if quantity_after < 0 {
                        laravel::validation::invalid!(quantity_delta => "The stock quantity cannot become negative.");
                    }

                    let now = laravel::now();
                    db::query!(
                        tx,
                        "UPDATE inventory_products SET quantity = {quantity_after}, updated_at = {now} WHERE tenant_id = {tenant_id} AND id = {product_id}"
                    )
                    .update()
                    .await?;
                    db::query!(
                        tx,
                        "INSERT INTO inventory_adjustments (tenant_id, inventory_product_id, user_id, quantity_delta, quantity_before, quantity_after, reason, idempotency_key, created_at, updated_at) VALUES ({tenant_id}, {product_id}, {user_id}, {quantity_delta}, {quantity_before}, {quantity_after}, {reason}, {idempotency_key}, {now}, {now}) RETURNING id"
                    )
                    .insert_returning()
                    .await?
                    .ok_or_else(|| laravel::abort(500))?;

                    Ok(())
                })
                .await;
                let latency = request_started.elapsed();
                assert!(result.is_ok());
                latencies.push(latency);
            }

            let elapsed = started.elapsed();
            latencies.sort();
            let p50 = latencies[latencies.len() / 2].as_secs_f64() * 1000.0;
            let p95 = latencies[latencies.len() * 95 / 100].as_secs_f64() * 1000.0;
            let throughput = latencies.len() as f64 / elapsed.as_secs_f64();

            if profile_queries {
                let query_data = queries.lock().unwrap();
                let database_elapsed: Duration = query_data.iter().sum();
                println!(
                    "db_queries={} db_elapsed_ms={:.2} db_time_share_percent={:.1}",
                    query_data.len(),
                    database_elapsed.as_secs_f64() * 1000.0,
                    database_elapsed.as_secs_f64() / elapsed.as_secs_f64() * 100.0
                );
            }

            println!(
                "runtime=rust-query-builder tenants=500 operations={} elapsed_ms={:.2} throughput_ops_per_second={:.2} p50_ms={:.2} p95_ms={:.2}",
                latencies.len(),
                elapsed.as_secs_f64() * 1000.0,
                throughput,
                p50,
                p95
            );

            Ok(())
        })
        .await
}

#[derive(db::FromRow)]
struct BenchmarkAdjustmentKey {
    quantity_delta: i64,
    reason: String,
}

#[laravel::test]
async fn failed_adjustment_record_creation_rolls_back_the_stock_update(app: Application) -> laravel::Result<()> {
    let tenant = Tenant::factory().create().await?;
    let product = product_for(&tenant, "ROLLBACK-1", 6).await?;

    let result = inventory::adjust(
        tenant.id,
        i64::MAX,
        product.id,
        4,
        "Cycle count".to_owned(),
        "rollback-1".to_owned(),
    )
    .await;

    assert!(result.is_err());
    let unchanged = InventoryProduct::find_or_fail(product.id).await?;
    assert_eq!(unchanged.quantity, 6);
    app.assert_database_count("inventory_adjustments", 0).await;

    Ok(())
}

#[laravel::test]
async fn summary_job_carries_tenant_id_and_queues(app: Application) -> laravel::Result<()> {
    let tenant = Tenant::factory().create().await?;
    let user = user_for(&tenant, "queue@example.com").await?;
    let queue = queue::fake();

    app.post("/app/inventory/summary")
        .acting_as(&user)
        .json(json!({}))
        .await
        .assert_ok();

    queue.assert_pushed_where::<RefreshInventorySummary>(|job| job.tenant_id == tenant.id);

    Ok(())
}

#[laravel::test]
async fn summary_job_updates_only_the_selected_tenant(app: Application) -> laravel::Result<()> {
    let tenant_a = Tenant::factory().create().await?;
    let tenant_b = Tenant::factory().create().await?;
    product_for(&tenant_a, "A-1", 4).await?;
    product_for(&tenant_a, "A-2", 2).await?;
    product_for(&tenant_b, "B-1", 9).await?;

    app.job(RefreshInventorySummary { tenant_id: tenant_a.id })
        .await
        .assert_succeeded();

    app.assert_database_has("tenants", json!({ "id": tenant_a.id, "inventory_product_count": 2 }))
        .await;
    app.assert_database_has("tenants", json!({ "id": tenant_b.id, "inventory_product_count": 0 }))
        .await;

    Ok(())
}
