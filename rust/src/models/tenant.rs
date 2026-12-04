use laravel::model::{Faker, IntoCreate, create, factory, model};

#[model(table = "tenants")]
pub struct Tenant {
    pub id: i64,
    pub name: String,
    #[default]
    pub inventory_product_count: i64,
    pub created_at: laravel::time::Timestamp,
    pub updated_at: laravel::time::Timestamp,
}

#[factory(Tenant)]
pub struct TenantFactory;

impl TenantFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<Tenant> {
        create!(Tenant { name: fake.company() })
    }
}
