use laravel::auth::Authenticated;
use laravel::prelude::*;

use crate::jobs::RefreshInventorySummary;
use crate::models::{InventoryProduct, User};

pub async fn index(Authenticated(user): Authenticated<User>) -> laravel::Result<Json<Vec<InventoryProduct>>> {
    let tenant_id = user.tenant_id.or_abort(403)?;
    let products = InventoryProduct::query()
        .filter(InventoryProduct::tenant_id.eq(tenant_id))
        .order_by(InventoryProduct::id.asc())
        .get()
        .await?;

    Ok(Json(products))
}

pub async fn refresh_summary(Authenticated(user): Authenticated<User>) -> laravel::Result<Json<serde_json::Value>> {
    let tenant_id = user.tenant_id.or_abort(403)?;
    RefreshInventorySummary { tenant_id }.dispatch().await?;

    Ok(Json(serde_json::json!({ "queued": true })))
}
