use axum::{
    extract::{Request, State},
    middleware::Next,
    response::Response,
};

use crate::{error::AppError, handlers::AppState};

pub const INTERNAL_SECRET_HEADER: &str = "x-internal-secret";

/// Validasi header X-Internal-Secret secara wajib pada seluruh endpoint /internal/*.
pub async fn require_internal_secret(
    State(state): State<AppState>,
    request: Request,
    next: Next,
) -> Result<Response, AppError> {
    let provided = request
        .headers()
        .get(INTERNAL_SECRET_HEADER)
        .and_then(|val| val.to_str().ok())
        .ok_or_else(|| {
            AppError::Unauthorized("Header X-Internal-Secret tidak ditemukan atau tidak valid.".to_string())
        })?;

    if !constant_time_eq(
        provided.as_bytes(),
        state.config.internal_api_secret.as_bytes(),
    ) {
        return Err(AppError::Unauthorized(
            "Autentikasi internal ditolak: X-Internal-Secret tidak cocok.".to_string(),
        ));
    }

    Ok(next.run(request).await)
}

fn constant_time_eq(a: &[u8], b: &[u8]) -> bool {
    if a.len() != b.len() {
        return false;
    }

    let mut diff = 0u8;
    for (&x, &y) in a.iter().zip(b.iter()) {
        diff |= x ^ y;
    }
    diff == 0
}
