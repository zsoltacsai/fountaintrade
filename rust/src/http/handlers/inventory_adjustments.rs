use laravel::prelude::*;

use crate::actions::inventory;
use crate::models::User;

#[laravel::input]
#[validate(authenticated)]
pub struct StoreInventoryAdjustment {
    #[validate(required)]
    pub quantity_delta: i64,
    #[validate(required, max_length(160))]
    pub reason: String,
    #[validate(required, max_length(100))]
    pub idempotency_key: String,
}

pub async fn store(
    Authenticated(user): Authenticated<User>,
    Params(product_id): Params<i64>,
    Valid(input): Valid<StoreInventoryAdjustment>,
) -> laravel::Result<Json<crate::models::InventoryAdjustment>> {
    let adjustment = inventory::adjust(
        user.tenant_id.or_abort(403)?,
        user.id,
        product_id,
        input.quantity_delta,
        input.reason,
        input.idempotency_key,
    )
    .await?;

    Ok(Json(adjustment))
}
