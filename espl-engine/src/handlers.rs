use axum::{
    extract::State,
    http::{header, HeaderMap, HeaderValue, StatusCode},
    response::IntoResponse,
    Json,
};
use chrono::Utc;
use chrono_tz::Asia::Jakarta;
use serde::Serialize;
use sqlx::PgPool;

use crate::{
    config::AppConfig,
    error::AppError,
    export::{build_export_workbook, build_export_workbook_from_rows, fetch_export_rows_readonly},
    models::{CalculateRequest, ExportRequest, ExportRowsRequest},
    overtime::{calculate_batch, TIMEZONE_ID},
};

#[derive(Clone)]
pub struct AppState {
    pub config: AppConfig,
    pub db_pool: PgPool,
}

#[derive(Serialize)]
pub struct HealthResponse {
    pub status: &'static str,
    pub service: &'static str,
    pub version: &'static str,
    pub timezone: &'static str,
    pub timestamp_wib: String,
}

/// GET /internal/health
pub async fn health() -> impl IntoResponse {
    let timestamp_wib = Utc::now()
        .with_timezone(&Jakarta)
        .format("%Y-%m-%d %H:%M:%S WIB")
        .to_string();

    (
        StatusCode::OK,
        Json(HealthResponse {
            status: "ok",
            service: "espl-engine",
            version: env!("CARGO_PKG_VERSION"),
            timezone: TIMEZONE_ID,
            timestamp_wib,
        }),
    )
}

/// POST /internal/calculate
pub async fn calculate(Json(payload): Json<CalculateRequest>) -> Result<impl IntoResponse, AppError> {
    if payload.items.is_empty() {
        return Err(AppError::Unprocessable {
            code: "EMPTY_ITEMS".to_string(),
            message: "Minimal 1 item karyawan lembur wajib dikirim untuk kalkulasi.".to_string(),
            details: None,
        });
    }

    let result = calculate_batch(&payload).map_err(|err| AppError::Unprocessable {
        code: err.code,
        message: err.message,
        details: None,
    })?;

    let status = if result.errors.is_empty() {
        StatusCode::OK
    } else {
        StatusCode::UNPROCESSABLE_ENTITY
    };

    Ok((status, Json(result)))
}

/// POST /internal/export
pub async fn export_xlsx(
    State(state): State<AppState>,
    Json(payload): Json<ExportRequest>,
) -> Result<impl IntoResponse, AppError> {
    let (rows, meta) = fetch_export_rows_readonly(&state.db_pool, &payload).await?;
    let bytes = build_export_workbook(&rows, &meta)?;

    let mut headers = HeaderMap::new();
    headers.insert(
        header::CONTENT_TYPE,
        HeaderValue::from_static(
            "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
        ),
    );

    let disposition = format!("attachment; filename=\"{}\"", meta.file_name);
    let disposition_val = HeaderValue::from_str(&disposition)
        .unwrap_or_else(|_| HeaderValue::from_static("attachment; filename=\"SPL-Export.xlsx\""));
    headers.insert(header::CONTENT_DISPOSITION, disposition_val);

    Ok((StatusCode::OK, headers, bytes))
}

/// POST /internal/export-rows
pub async fn export_xlsx_from_rows(
    Json(payload): Json<ExportRowsRequest>,
) -> Result<impl IntoResponse, AppError> {
    let (bytes, file_name) = build_export_workbook_from_rows(payload)?;

    let mut headers = HeaderMap::new();
    headers.insert(
        header::CONTENT_TYPE,
        HeaderValue::from_static(
            "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
        ),
    );

    let disposition = format!("attachment; filename=\"{file_name}\"");
    let disposition_val = HeaderValue::from_str(&disposition)
        .unwrap_or_else(|_| HeaderValue::from_static("attachment; filename=\"SPL-Export.xlsx\""));
    headers.insert(header::CONTENT_DISPOSITION, disposition_val);

    Ok((StatusCode::OK, headers, bytes))
}
