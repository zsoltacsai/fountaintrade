use laravel::model::model;
use laravel::time::Timestamp;

#[model(table = "inventory_products")]
pub struct InventoryProduct {
    pub id: i64,
    pub tenant_id: i64,
    pub sku: String,
    pub name: String,
    pub quantity: i64,
    pub created_at: Timestamp,
    pub updated_at: Timestamp,
}
