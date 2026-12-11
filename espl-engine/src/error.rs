use axum::{
    http::StatusCode,
    response::{IntoResponse, Response},
    Json,
};
use serde::Serialize;

#[derive(Debug, Serialize)]
pub struct ErrorBody {
    pub valid: bool,
    pub error_code: String,
    pub message: String,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub details: Option<serde_json::Value>,
}

#[derive(Debug)]
pub enum AppError {
    Unauthorized(String),
    Unprocessable {
        code: String,
        message: String,
        details: Option<serde_json::Value>,
    },
    Database(String),
    Export(String),
}

impl IntoResponse for AppError {
    fn into_response(self) -> Response {
        match self {
            Self::Unauthorized(message) => (
                StatusCode::UNAUTHORIZED,
                Json(ErrorBody {
                    valid: false,
                    error_code: "UNAUTHORIZED".to_string(),
                    message,
                    details: None,
                }),
            )
                .into_response(),
            Self::Unprocessable {
                code,
                message,
                details,
            } => (
                StatusCode::UNPROCESSABLE_ENTITY,
                Json(ErrorBody {
                    valid: false,
                    error_code: code,
                    message,
                    details,
                }),
            )
                .into_response(),
            Self::Database(message) => (
                StatusCode::SERVICE_UNAVAILABLE,
                Json(ErrorBody {
                    valid: false,
                    error_code: "DATABASE_ERROR".to_string(),
                    message,
                    details: None,
                }),
            )
                .into_response(),
            Self::Export(message) => (
                StatusCode::INTERNAL_SERVER_ERROR,
                Json(ErrorBody {
                    valid: false,
                    error_code: "EXPORT_ERROR".to_string(),
                    message,
                    details: None,
                }),
            )
                .into_response(),
        }
    }
}
