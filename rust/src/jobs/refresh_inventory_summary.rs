use laravel::model::update;
use laravel::queue::{Queueable, job};

use crate::models::{InventoryProduct, Tenant};

#[derive(Queueable)]
pub struct RefreshInventorySummary {
    pub tenant_id: i64,
}

#[job(name = "inventory.refresh-summary")]
impl RefreshInventorySummary {
    pub async fn handle(self) -> laravel::Result<()> {
        let product_count = InventoryProduct::query()
            .filter(InventoryProduct::tenant_id.eq(self.tenant_id))
            .count()
            .await? as i64;

        update!(Tenant::query().filter(Tenant::id.eq(self.tenant_id)) {
            inventory_product_count: product_count,
        })
        .await?;

        Ok(())
    }
}
