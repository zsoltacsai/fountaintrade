use laravel::db::AnyTransaction;

pub async fn migrate(tx: &mut AnyTransaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("inventory_adjustments", |table| {
            table.id();
            table.foreign_id("tenant_id").constrained().cascade_on_delete();
            table
                .foreign_id("inventory_product_id")
                .constrained()
                .cascade_on_delete();
            table.foreign_id("user_id").constrained().cascade_on_delete();
            table.big_integer("quantity_delta");
            table.big_integer("quantity_before");
            table.big_integer("quantity_after");
            table.string("reason").length(160);
            table.string("idempotency_key").length(100);
            table.timestamps();
            table
                .unique(["tenant_id", "inventory_product_id", "idempotency_key"])
                .name("inventory_adjustments_idempotency_unique");
            table.index(["tenant_id", "inventory_product_id", "id"]);
        })
        .await
}
