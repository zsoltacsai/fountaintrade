use laravel::model::model;
use laravel::time::Timestamp;

#[model]
pub struct InventoryAdjustment {
    pub id: i64,
    pub tenant_id: i64,
    pub inventory_product_id: i64,
    pub user_id: i64,
    pub quantity_delta: i64,
    pub quantity_before: i64,
    pub quantity_after: i64,
    pub reason: String,
    pub idempotency_key: String,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,
}
