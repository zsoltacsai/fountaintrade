use laravel::auth::{Auth, RedirectIfAuthenticated};
use laravel::hash::Password;
use laravel::inertia::{self, Page, props};
use laravel::prelude::*;

use crate::models::User;

#[laravel::input]
#[validate(anyone)]
pub struct Credentials {
    #[transform(lowercase)]
    #[validate(required, email)]
    pub email: String,
    #[validate(required)]
    pub password: Password,
}

#[laravel::auth::page(login)]
pub async fn show() -> Page {
    inertia::render("Auth/Login", props! {})
}

pub async fn create(auth: Auth<User>, Valid(credentials): Valid<Credentials>) -> laravel::Result<Redirect> {
    auth.attempt(&credentials.email, &credentials.password).await?;

    Ok(Redirect::to("/app/inventory/products"))
}

pub fn guest_middleware() -> RedirectIfAuthenticated {
    RedirectIfAuthenticated
}
