use std::{fs, path::Path};

use axum::{
    body::Body,
    http::{Method, Request, StatusCode},
};
use http_body_util::BodyExt;
use rust_decimal::Decimal;
use serde::Deserialize;
use sqlx::postgres::PgPoolOptions;
use tower::ServiceExt;

use espl_engine::{
    config::AppConfig,
    create_router,
    export::{build_export_workbook, ExportMetadata, ExportRow},
    handlers::AppState,
    models::{DayType, OvertimeItemInput, OvertimeScheme},
    overtime::{calculate_batch, calculate_item, get_cutoff_period, parse_holiday_set},
};

#[derive(Debug, Deserialize)]
struct GoldenTestFile {
    test_cases: Vec<GoldenTestCase>,
}

#[derive(Debug, Deserialize)]
struct GoldenTestCase {
    id: String,
    #[serde(default)]
    scope: Option<String>,
    title: String,
    input: serde_json::Value,
    expected: serde_json::Value,
}

#[derive(Debug, Deserialize)]
struct GoldenInput {
    overtime_date: String,
    #[serde(default)]
    day_type: Option<DayType>,
    #[serde(default = "default_scheme")]
    overtime_scheme: OvertimeScheme,
    start_time: String,
    finish_time: String,
    #[serde(default)]
    is_no_break: bool,
    #[serde(default)]
    has_manual_break_override: bool,
    #[serde(default)]
    break_hours_input: Option<Decimal>,
    #[serde(default)]
    used_monthly_hours: Decimal,
}

fn default_scheme() -> OvertimeScheme {
    OvertimeScheme::Index
}

fn load_test_cases() -> GoldenTestFile {
    let manifest_dir = Path::new(env!("CARGO_MANIFEST_DIR"));
    let primary = manifest_dir.join("../docs/TEST_CASES.json");
    let fallback = manifest_dir.join("../docs/GOLDEN_TESTS.json");

    let target = if primary.exists() {
        primary
    } else if fallback.exists() {
        fallback
    } else {
        panic!(
            "Berkas golden test tidak ditemukan di {} maupun {}",
            primary.display(),
            fallback.display()
        );
    };

    let raw = fs::read_to_string(&target)
        .unwrap_or_else(|e| panic!("Gagal membaca {}: {e}", target.display()));
    serde_json::from_str(&raw)
        .unwrap_or_else(|e| panic!("Gagal parsing JSON {}: {e}", target.display()))
}

fn test_app_state() -> AppState {
    AppState {
        config: AppConfig {
            host: "127.0.0.1".to_string(),
            port: 8081,
            internal_api_secret: "test-secret-kcc-2026".to_string(),
            database_url: "postgres://postgres:postgres@127.0.0.1:5432/espl".to_string(),
        },
        db_pool: PgPoolOptions::new()
            .connect_lazy("postgres://postgres:postgres@127.0.0.1:5432/espl")
            .expect("lazy pool init"),
    }
}

#[tokio::test]
async fn verify_all_golden_test_cases_from_docs_json() {
    let dataset = load_test_cases();
    assert!(
        dataset.test_cases.len() >= 15,
        "Minimal harus terdapat 15 skenario uji."
    );

    let router = create_router(test_app_state());
    let empty_holidays = parse_holiday_set(&[]).unwrap();

    for tc in dataset.test_cases {
        if tc.scope.as_deref() == Some("espl-web") {
            continue;
        }

        let input: GoldenInput = serde_json::from_value(tc.input.clone())
            .unwrap_or_else(|e| panic!("[{}] Gagal parse GoldenInput: {e}", tc.id));

        let exp_valid = tc
            .expected
            .get("valid")
            .and_then(|v| v.as_bool())
            .expect("expected.valid wajib ada");

        let item_input = OvertimeItemInput {
            employee_id: Some("100049".to_string()),
            employee_name: None,
            overtime_date: Some(input.overtime_date.clone()),
            day_type: input.day_type,
            overtime_scheme: input.overtime_scheme,
            start_time: input.start_time.clone(),
            finish_time: input.finish_time.clone(),
            is_no_break: input.is_no_break,
            has_manual_break_override: input.has_manual_break_override,
            break_hours_input: input.break_hours_input,
            break_minutes_input: None,
            used_monthly_hours: input.used_monthly_hours,
        };

        if exp_valid {
            let calc = calculate_item(&item_input, None, None, &empty_holidays)
                .unwrap_or_else(|e| panic!("[{}] {} gagal tak terduga: {:?}", tc.id, tc.title, e));

            assert_eq!(
                calc.is_cross_midnight,
                tc.expected["is_cross_midnight"].as_bool().unwrap(),
                "[{}] is_cross_midnight mismatch",
                tc.id
            );
            assert_eq!(
                format!("{:.2}", calc.gross_hours),
                tc.expected["gross_hours"].as_str().unwrap(),
                "[{}] gross_hours mismatch",
                tc.id
            );
            assert_eq!(
                format!("{:.2}", calc.break_hours),
                tc.expected["break_hours"].as_str().unwrap(),
                "[{}] break_hours mismatch",
                tc.id
            );
            assert_eq!(
                format!("{:.2}", calc.raw_net_hours),
                tc.expected["raw_net_hours"].as_str().unwrap(),
                "[{}] raw_net_hours mismatch",
                tc.id
            );
            assert_eq!(
                format!("{:.1}", calc.actual_hours),
                tc.expected["actual_hours"].as_str().unwrap(),
                "[{}] actual_hours mismatch",
                tc.id
            );
            assert_eq!(
                format!("{:.2}", calc.idx_1_5x),
                tc.expected["idx_1_5x"].as_str().unwrap(),
                "[{}] idx_1_5x mismatch",
                tc.id
            );
            assert_eq!(
                format!("{:.2}", calc.idx_2x),
                tc.expected["idx_2x"].as_str().unwrap(),
                "[{}] idx_2x mismatch",
                tc.id
            );
            assert_eq!(
                format!("{:.2}", calc.idx_3x),
                tc.expected["idx_3x"].as_str().unwrap(),
                "[{}] idx_3x mismatch",
                tc.id
            );
            assert_eq!(
                format!("{:.2}", calc.idx_4x),
                tc.expected["idx_4x"].as_str().unwrap(),
                "[{}] idx_4x mismatch",
                tc.id
            );
            assert_eq!(
                format!("{:.2}", calc.total_index),
                tc.expected["total_index"].as_str().unwrap(),
                "[{}] total_index mismatch",
                tc.id
            );
            assert_eq!(
                calc.quota_exceeded,
                tc.expected["quota_exceeded"].as_bool().unwrap(),
                "[{}] quota_exceeded mismatch",
                tc.id
            );

            if let Some(acc_want) = tc.expected.get("accumulated_hours").and_then(|v| v.as_str()) {
                assert_eq!(
                    format!("{:.1}", calc.accumulated_hours),
                    acc_want,
                    "[{}] accumulated_hours mismatch",
                    tc.id
                );
            }
            if let Some(blocked_want) = tc
                .expected
                .get("submission_blocked")
                .and_then(|v| v.as_bool())
            {
                assert_eq!(
                    calc.submission_blocked, blocked_want,
                    "[{}] submission_blocked mismatch",
                    tc.id
                );
            }
            if let Some(cutoff_obj) = tc.expected.get("cutoff_period") {
                assert_eq!(
                    calc.cutoff_period.start_date,
                    cutoff_obj["start_date"].as_str().unwrap(),
                    "[{}] cutoff start_date mismatch",
                    tc.id
                );
                assert_eq!(
                    calc.cutoff_period.end_date,
                    cutoff_obj["end_date"].as_str().unwrap(),
                    "[{}] cutoff end_date mismatch",
                    tc.id
                );
            }
        } else {
            // Uji langsung lewat HTTP endpoint POST /internal/calculate
            let body_json = serde_json::json!({
                "items": [{
                    "employee_id": "100389",
                    "overtime_date": input.overtime_date,
                    "day_type": input.day_type,
                    "overtime_scheme": input.overtime_scheme,
                    "start_time": input.start_time,
                    "finish_time": input.finish_time,
                    "is_no_break": input.is_no_break,
                    "has_manual_break_override": input.has_manual_break_override,
                    "break_hours_input": input.break_hours_input,
                    "used_monthly_hours": input.used_monthly_hours,
                }]
            });

            let response = router
                .clone()
                .oneshot(
                    Request::builder()
                        .method(Method::POST)
                        .uri("/internal/calculate")
                        .header("content-type", "application/json")
                        .header("x-internal-secret", "test-secret-kcc-2026")
                        .body(Body::from(body_json.to_string()))
                        .unwrap(),
                )
                .await
                .unwrap();

            assert_eq!(
                response.status(),
                StatusCode::UNPROCESSABLE_ENTITY,
                "[{}] harus mengembalikan HTTP 422",
                tc.id
            );

            let bytes = response.into_body().collect().await.unwrap().to_bytes();
            let json: serde_json::Value = serde_json::from_slice(&bytes).unwrap();
            assert_eq!(json["valid"], false);
            assert_eq!(json["ui_error_popup"], true);
            assert_eq!(
                json["errors"][0]["error_code"].as_str().unwrap(),
                tc.expected["error_code"].as_str().unwrap(),
                "[{}] error_code mismatch",
                tc.id
            );
        }
    }
}

#[tokio::test]
async fn middleware_enforces_x_internal_secret_on_internal_routes() {
    let router = create_router(test_app_state());

    // Tanpa header -> 401
    let no_header = router
        .clone()
        .oneshot(
            Request::builder()
                .method(Method::GET)
                .uri("/internal/health")
                .body(Body::empty())
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(no_header.status(), StatusCode::UNAUTHORIZED);

    // Header salah -> 401
    let bad_header = router
        .clone()
        .oneshot(
            Request::builder()
                .method(Method::GET)
                .uri("/internal/health")
                .header("x-internal-secret", "wrong-secret")
                .body(Body::empty())
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(bad_header.status(), StatusCode::UNAUTHORIZED);

    // Header valid -> 200 OK
    let valid_res = router
        .oneshot(
            Request::builder()
                .method(Method::GET)
                .uri("/internal/health")
                .header("X-Internal-Secret", "test-secret-kcc-2026")
                .body(Body::empty())
                .unwrap(),
        )
        .await
        .unwrap();
    assert_eq!(valid_res.status(), StatusCode::OK);
    let bytes = valid_res.into_body().collect().await.unwrap().to_bytes();
    let body: serde_json::Value = serde_json::from_slice(&bytes).unwrap();
    assert_eq!(body["status"], "ok");
    assert_eq!(body["timezone"], "Asia/Jakarta");
}

#[test]
fn holiday_list_and_batch_duplicate_slot_detection_work_correctly() {
    let req = espl_engine::models::CalculateRequest {
        overtime_date: Some("2026-08-17".to_string()),
        day_type: None, // Biarkan engine deteksi otomatis dari daftar libur
        holidays: vec!["2026-08-17".to_string()],
        items: vec![
            OvertimeItemInput {
                employee_id: Some("100389".to_string()),
                employee_name: Some("Ahmat Alfatah".to_string()),
                overtime_date: None,
                day_type: None,
                overtime_scheme: OvertimeScheme::Index,
                start_time: "08:00".to_string(),
                finish_time: "17:00".to_string(),
                is_no_break: false,
                has_manual_break_override: false,
                break_hours_input: None,
                break_minutes_input: None,
                used_monthly_hours: Decimal::ZERO,
            },
            OvertimeItemInput {
                employee_id: Some("100389".to_string()),
                employee_name: Some("Ahmat Alfatah".to_string()),
                overtime_date: None,
                day_type: None,
                overtime_scheme: OvertimeScheme::Index,
                start_time: "10:00".to_string(),
                finish_time: "14:00".to_string(),
                is_no_break: false,
                has_manual_break_override: false,
                break_hours_input: None,
                break_minutes_input: None,
                used_monthly_hours: Decimal::ZERO,
            },
        ],
    };

    let res = calculate_batch(&req).unwrap();
    assert!(!res.valid);
    assert!(res.ui_error_popup);
    assert_eq!(res.summary.valid_items, 1);
    assert_eq!(res.summary.invalid_items, 1);
    assert_eq!(res.errors[0].error_code, "DUPLICATE_OVERTIME_SLOT");
}

#[test]
fn cutoff_period_transitions_correctly_across_month_and_year_boundaries() {
    let p1 = get_cutoff_period(chrono::NaiveDate::from_ymd_opt(2026, 12, 15).unwrap());
    assert_eq!(p1.start_date, "2026-11-16");
    assert_eq!(p1.end_date, "2026-12-15");

    let p2 = get_cutoff_period(chrono::NaiveDate::from_ymd_opt(2026, 12, 16).unwrap());
    assert_eq!(p2.start_date, "2026-12-16");
    assert_eq!(p2.end_date, "2027-01-15");
    assert_eq!(p2.period_year, 2027);
    assert_eq!(p2.period_month, 1);
}

#[test]
fn build_export_workbook_produces_valid_xlsx_zip_binary() {
    let rows = vec![ExportRow {
        spl_number: "KGI-FO-HR-0001".to_string(),
        overtime_date: "2026-12-08".to_string(),
        day_type: "REGULAR".to_string(),
        employee_code: "100142".to_string(),
        full_name: "Sendi Prayoga".to_string(),
        position: "Operator".to_string(),
        section: "CUTTING".to_string(),
        group_shift: "A".to_string(),
        overtime_scheme: "INDEX".to_string(),
        start_time: "17:00".to_string(),
        finish_time: "20:00".to_string(),
        is_no_break: true,
        gross_hours: Decimal::new(300, 2),
        break_hours: Decimal::new(0, 2),
        actual_hours: Decimal::new(30, 1),
        idx_1_5x: Decimal::new(100, 2),
        idx_2x: Decimal::new(200, 2),
        idx_3x: Decimal::new(0, 2),
        idx_4x: Decimal::new(0, 2),
        total_index: Decimal::new(550, 2),
        reason: "Kejar target produksi".to_string(),
        notes: "Operator line A".to_string(),
        status: "VERIFIED_HR".to_string(),
    }];

    let meta = ExportMetadata {
        exported_at_wib: "2026-12-08 11:55:00 WIB".to_string(),
        exported_by: "Endah Pujiastuti (HR)".to_string(),
        filter_status: "VERIFIED_HR".to_string(),
        filter_section: "CUTTING".to_string(),
        filter_date_range: "2026-11-16 s/d 2026-12-15".to_string(),
        filter_period: "12/2026 (Cut-off 16-15)".to_string(),
        filter_employee: "Semua Karyawan".to_string(),
        filter_search: "-".to_string(),
        file_name: "SPL - CUTTING.xlsx".to_string(),
    };

    let bytes = build_export_workbook(&rows, &meta).expect("workbook generation");
    assert!(bytes.len() > 2000);
    // File .xlsx berbasis format ZIP OOXML (magic bytes PK\x03\x04)
    assert_eq!(&bytes[0..4], b"PK\x03\x04");
}

#[test]
fn export_request_accepts_string_numbers_and_export_rows_builds_xlsx() {
    let parsed: espl_engine::models::ExportRequest = serde_json::from_str(
        r#"{"cutoff_year":"2026","cutoff_month":"12","department_id":"1","status":"ALL"}"#,
    )
    .expect("ExportRequest harus menerima angka maupun string angka");
    assert_eq!(parsed.cutoff_year, Some(2026));
    assert_eq!(parsed.cutoff_month, Some(12));
    assert_eq!(parsed.department_id, Some(1));

    let payload: espl_engine::models::ExportRowsRequest = serde_json::from_str(
        r#"{
            "rows": [{
                "spl_number": "KGI-FO-HR-0099",
                "overtime_date": "2026-12-08",
                "day_type": "REGULAR",
                "employee_code": "100142",
                "full_name": "Sendi Prayoga",
                "position": "Operator",
                "section": "CUTTING",
                "group_shift": "A",
                "overtime_scheme": "INDEX",
                "start_time": "17:00",
                "finish_time": "19:00",
                "is_no_break": false,
                "gross_hours": 2.0,
                "break_hours": 0.0,
                "actual_hours": 2.0,
                "idx_1_5x": 1.0,
                "idx_2x": 1.0,
                "idx_3x": 0.0,
                "idx_4x": 0.0,
                "total_index": 3.5,
                "reason": "Test export rows",
                "notes": "",
                "status": "VERIFIED_HR"
            }],
            "metadata": {
                "exported_by": "HR Test",
                "filter_status": "ALL",
                "filter_section": "ALL",
                "filter_date_range": "2026-11-16 s/d 2026-12-15",
                "filter_period": "12/2026 (Cut-off 16-15)",
                "filter_employee": "ALL",
                "filter_search": "-",
                "file_name": "SPL-Export-Test.xlsx"
            }
        }"#,
    )
    .expect("ExportRowsRequest harus valid");

    let (bytes, file_name) =
        espl_engine::export::build_export_workbook_from_rows(payload).expect("build_export_workbook_from_rows");
    assert_eq!(file_name, "SPL-Export-Test.xlsx");
    assert_eq!(&bytes[0..4], b"PK\x03\x04");
}
