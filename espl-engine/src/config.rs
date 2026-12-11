use std::env;

#[derive(Clone, Debug)]
pub struct AppConfig {
    pub host: String,
    pub port: u16,
    pub internal_api_secret: String,
    pub database_url: String,
}

impl AppConfig {
    /// Muat konfigurasi runtime dari environment variables.
    /// Memaksa bind default 127.0.0.1:8081 sesuai ARCHITECTURE_RULES.md.
    pub fn from_env() -> Result<Self, String> {
        let host = env::var("ENGINE_HOST").unwrap_or_else(|_| "127.0.0.1".to_string());
        if host != "127.0.0.1" && host != "::1" && host != "localhost" {
            return Err(format!(
                "ENGINE_HOST '{host}' dilarang: espl-engine wajib hanya bind ke loopback lokal (127.0.0.1)."
            ));
        }

        let port = env::var("ENGINE_PORT")
            .unwrap_or_else(|_| "8081".to_string())
            .parse::<u16>()
            .map_err(|_| "ENGINE_PORT harus berupa nomor port TCP yang valid.".to_string())?;

        let internal_api_secret = env::var("INTERNAL_API_SECRET")
            .map_err(|_| "INTERNAL_API_SECRET wajib diatur pada environment.".to_string())?;
        if internal_api_secret.trim().is_empty() {
            return Err("INTERNAL_API_SECRET tidak boleh kosong.".to_string());
        }

        let database_url = env::var("DATABASE_URL")
            .unwrap_or_else(|_| "postgres://postgres:postgres@127.0.0.1:5432/espl".to_string());

        Ok(Self {
            host,
            port,
            internal_api_secret,
            database_url,
        })
    }
}
