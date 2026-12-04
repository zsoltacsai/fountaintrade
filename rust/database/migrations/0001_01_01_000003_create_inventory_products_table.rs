use laravel::db::AnyTransaction;

pub async fn migrate(tx: &mut AnyTransaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("inventory_products", |table| {
            table.id();
            table.foreign_id("tenant_id").constrained().cascade_on_delete();
            table.string("sku");
            table.string("name");
            table.big_integer("quantity").default(0);
            table.timestamps();
            table.unique(["tenant_id", "sku"]);
        })
        .await
}
