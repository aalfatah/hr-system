use std::net::SocketAddr;

use sqlx::postgres::PgPoolOptions;
use tokio::net::TcpListener;
use tracing::info;
use tracing_subscriber::EnvFilter;

use espl_engine::{config::AppConfig, create_router, handlers::AppState};

#[tokio::main]
async fn main() {
    let _ = dotenvy::dotenv();

    tracing_subscriber::fmt()
        .with_env_filter(
            EnvFilter::try_from_default_env()
                .unwrap_or_else(|_| EnvFilter::new("espl_engine=info")),
        )
        .init();

    let config = match AppConfig::from_env() {
        Ok(cfg) => cfg,
        Err(err) => {
            eprintln!("Konfigurasi espl-engine tidak valid: {err}");
            std::process::exit(1);
        }
    };

    let db_pool = PgPoolOptions::new()
        .max_connections(5)
        .connect_lazy(&config.database_url)
        .expect("Gagal menginisialisasi lazy PostgreSQL pool");

    let bind_addr: SocketAddr = format!("{}:{}", config.host, config.port)
        .parse()
        .expect("Alamat bind ENGINE_HOST:ENGINE_PORT tidak valid");

    let app = create_router(AppState { config, db_pool });

    info!(%bind_addr, "espl-engine siap melayani pada loopback lokal (Asia/Jakarta)");

    let listener = TcpListener::bind(bind_addr)
        .await
        .expect("Gagal bind TCP listener espl-engine");

    axum::serve(listener, app)
        .await
        .expect("Server espl-engine berhenti dengan error");
}
