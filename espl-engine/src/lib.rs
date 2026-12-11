pub mod config;
pub mod error;
pub mod export;
pub mod handlers;
pub mod middleware;
pub mod models;
pub mod overtime;

use axum::{
    middleware as axum_middleware,
    routing::{get, post},
    Router,
};

use crate::handlers::{calculate, export_xlsx, export_xlsx_from_rows, health, AppState};
use crate::middleware::require_internal_secret;

/// Bangun router Axum lengkap dengan proteksi middleware X-Internal-Secret untuk semua rute /internal/*.
pub fn create_router(state: AppState) -> Router {
    let internal_routes = Router::new()
        .route("/health", get(health))
        .route("/calculate", post(calculate))
        .route("/export", post(export_xlsx))
        .route("/export-rows", post(export_xlsx_from_rows))
        .route_layer(axum_middleware::from_fn_with_state(
            state.clone(),
            require_internal_secret,
        ));

    Router::new()
        .nest("/internal", internal_routes)
        .with_state(state)
}
