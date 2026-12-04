use laravel::db::AnyTransaction;

pub async fn migrate(tx: &mut AnyTransaction<'_>) -> laravel::Result<()> {
    tx.schema()
        .create("tenants", |table| {
            table.id();
            table.string("name");
            table.big_integer("inventory_product_count").default(0);
            table.timestamps();
        })
        .await
}
