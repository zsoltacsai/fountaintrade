use crate::http::handlers::inventory_adjustments;
use crate::http::handlers::inventory_products;
use crate::http::handlers::login;
use crate::http::handlers::welcome;
use laravel::auth::Authenticate;
use laravel::prelude::*;

pub fn routes(route: &mut Router) {
    route.get("/", welcome::show);
    route.get("/login", login::show).middleware(login::guest_middleware());
    route.post("/login", login::create);

    route.prefix("/app/inventory").middleware(Authenticate).group(|route| {
        route.get("/products", inventory_products::index);
        route.post("/products/{product_id}/adjustments", inventory_adjustments::store);
        route.post("/summary", inventory_products::refresh_summary);
    });

    route.fallback(async || laravel::abort(404));
}
