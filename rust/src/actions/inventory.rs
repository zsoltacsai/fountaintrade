use laravel::db;
use laravel::model::{create, update};

use crate::models::{InventoryAdjustment, InventoryProduct};

pub async fn adjust(
    tenant_id: i64,
    user_id: i64,
    product_id: i64,
    quantity_delta: i64,
    reason: String,
    idempotency_key: String,
) -> laravel::Result<InventoryAdjustment> {
    db::transaction(async |_| {
        if quantity_delta == 0 {
            laravel::validation::invalid!(quantity_delta => "The quantity change must not be zero.");
        }

        let mut product = InventoryProduct::query()
            .filter(InventoryProduct::id.eq(product_id))
            .filter(InventoryProduct::tenant_id.eq(tenant_id))
            .lock_for_update()
            .first_or_fail()
            .await?;

        if let Some(adjustment) = InventoryAdjustment::query()
            .filter(InventoryAdjustment::tenant_id.eq(tenant_id))
            .filter(InventoryAdjustment::inventory_product_id.eq(product_id))
            .filter(InventoryAdjustment::idempotency_key.eq(&idempotency_key))
            .first()
            .await?
        {
            if adjustment.quantity_delta != quantity_delta || adjustment.reason != reason {
                return Err(laravel::abort(409));
            }

            return Ok(adjustment);
        }

        let quantity_before = product.quantity;
        let quantity_after = quantity_before.checked_add(quantity_delta).ok_or_else(|| {
            laravel::validation::InvalidInput::new()
                .with("quantity_delta", "The resulting stock quantity is out of range.")
        })?;

        if quantity_after < 0 {
            laravel::validation::invalid!(quantity_delta => "The stock quantity cannot become negative.");
        }

        update!(product {
            quantity: quantity_after
        })
        .await?;

        create!(InventoryAdjustment {
            tenant_id,
            inventory_product_id: product.id,
            user_id,
            quantity_delta,
            quantity_before,
            quantity_after,
            reason,
            idempotency_key,
        })
        .await
    })
    .await
}
