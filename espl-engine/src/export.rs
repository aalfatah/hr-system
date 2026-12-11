use std::collections::HashSet;

use chrono::{NaiveDate, Utc};
use chrono_tz::Asia::Jakarta;
use rust_decimal::{prelude::ToPrimitive, Decimal, RoundingStrategy};
use rust_xlsxwriter::{Color, Format, FormatAlign, FormatBorder, Workbook};
use serde_json::Value;
use sqlx::{PgPool, Postgres, QueryBuilder, Row};

use crate::{
    error::AppError,
    models::{DayType, ExportRequest, ExportRowsRequest, OvertimeItemInput, OvertimeScheme},
    overtime::{
        calculate_item, current_date_wib, get_cutoff_period, get_cutoff_range_for_period,
        parse_overtime_date,
    },
};

#[derive(Clone, Debug)]
pub struct ExportRow {
    pub spl_number: String,
    pub overtime_date: String,
    pub day_type: String,
    pub employee_code: String,
    pub full_name: String,
    pub position: String,
    pub section: String,
    pub group_shift: String,
    pub overtime_scheme: String,
    pub start_time: String,
    pub finish_time: String,
    pub is_no_break: bool,
    pub gross_hours: Decimal,
    pub break_hours: Decimal,
    pub actual_hours: Decimal,
    pub idx_1_5x: Decimal,
    pub idx_2x: Decimal,
    pub idx_3x: Decimal,
    pub idx_4x: Decimal,
    pub total_index: Decimal,
    pub reason: String,
    pub notes: String,
    pub status: String,
}

#[derive(Clone, Debug)]
pub struct ExportMetadata {
    pub exported_at_wib: String,
    pub exported_by: String,
    pub filter_status: String,
    pub filter_section: String,
    pub filter_date_range: String,
    pub filter_period: String,
    pub filter_employee: String,
    pub filter_search: String,
    pub file_name: String,
}

pub fn resolve_export_date_range(req: &ExportRequest) -> Result<(NaiveDate, NaiveDate, String), AppError> {
    if let (Some(year), Some(month)) = (req.cutoff_year, req.cutoff_month) {
        let (start, end) = get_cutoff_range_for_period(year, month).map_err(|msg| {
            AppError::Unprocessable {
                code: "INVALID_CUTOFF_PERIOD".to_string(),
                message: msg,
                details: None,
            }
        })?;
        return Ok((start, end, format!("{month:02}/{year:04} (Cut-off 16-15)")));
    }

    if let (Some(raw_start), Some(raw_end)) = (req.start_date.as_deref(), req.end_date.as_deref()) {
        let start = parse_overtime_date(raw_start).map_err(|e| AppError::Unprocessable {
            code: e.code,
            message: e.message,
            details: None,
        })?;
        let end = parse_overtime_date(raw_end).map_err(|e| AppError::Unprocessable {
            code: e.code,
            message: e.message,
            details: None,
        })?;
        if end < start {
            return Err(AppError::Unprocessable {
                code: "INVALID_DATE_RANGE".to_string(),
                message: "end_date tidak boleh lebih awal dari start_date.".to_string(),
                details: None,
            });
        }
        return Ok((start, end, "-".to_string()));
    }

    let cutoff = get_cutoff_period(current_date_wib());
    let start = NaiveDate::parse_from_str(&cutoff.start_date, "%Y-%m-%d").map_err(|e| {
        AppError::Export(format!("Gagal parsing start_date cut-off default: {e}"))
    })?;
    let end = NaiveDate::parse_from_str(&cutoff.end_date, "%Y-%m-%d").map_err(|e| {
        AppError::Export(format!("Gagal parsing end_date cut-off default: {e}"))
    })?;
    Ok((
        start,
        end,
        format!("{:02}/{:04} (Cut-off 16-15)", cutoff.period_month, cutoff.period_year),
    ))
}

/// Eksekusi query read-only ke PostgreSQL untuk menarik data transaksi SPL.
pub async fn fetch_export_rows_readonly(
    pool: &PgPool,
    req: &ExportRequest,
) -> Result<(Vec<ExportRow>, ExportMetadata), AppError> {
    let (start_date, end_date, filter_period) = resolve_export_date_range(req)?;

    let mut tx = pool
        .begin()
        .await
        .map_err(|e| AppError::Database(format!("Gagal membuka transaksi PostgreSQL: {e}")))?;

    sqlx::query("SET TRANSACTION READ ONLY")
        .execute(&mut *tx)
        .await
        .map_err(|e| AppError::Database(format!("Gagal mengaktifkan READ ONLY transaction: {e}")))?;

    let dept_label = if let Some(dept_id) = req.department_id {
        let dept_row = sqlx::query("SELECT code, name FROM departments WHERE id = $1")
            .bind(dept_id)
            .fetch_optional(&mut *tx)
            .await
            .map_err(|e| AppError::Database(format!("Gagal query departemen: {e}")))?;

        match dept_row {
            Some(row) => {
                let code: String = row.try_get("code").unwrap_or_default();
                let name: String = row.try_get("name").unwrap_or_default();
                format!("{code} - {name}")
            }
            None => format!("ID #{dept_id}"),
        }
    } else {
        "Semua Departemen".to_string()
    };

    let mut qb: QueryBuilder<'_, Postgres> = QueryBuilder::new(
        "SELECT sr.spl_number, sr.overtime_date, sr.day_type::text AS day_type, \
         sr.reason, sr.status::text AS status, \
         d.code AS department_code, \
         e.employee_code, e.full_name, e.position, e.group_shift, e.overtime_scheme::text AS overtime_scheme, \
         COALESCE(si.actual_start, si.planned_start) AS effective_start, \
         COALESCE(si.actual_end, si.planned_end) AS effective_end, \
         COALESCE(si.actual_break_min, si.planned_break_min)::integer AS effective_break_min, \
         COALESCE(si.actual_hours, si.planned_hours) AS effective_hours, \
         si.is_no_break, si.has_manual_break_override, si.calculation_meta_json, COALESCE(si.notes, '') AS notes \
         FROM spl_items si \
         INNER JOIN spl_requests sr ON sr.id = si.spl_request_id \
         INNER JOIN departments d ON d.id = sr.department_id \
         INNER JOIN employees e ON e.id = si.employee_id \
         WHERE sr.overtime_date >= ",
    );
    qb.push_bind(start_date);
    qb.push(" AND sr.overtime_date <= ");
    qb.push_bind(end_date);

    if let Some(dept_id) = req.department_id {
        qb.push(" AND sr.department_id = ");
        qb.push_bind(dept_id);
    }

    if let Some(status) = req.status.as_deref().map(str::trim).filter(|s| !s.is_empty() && !s.eq_ignore_ascii_case("ALL")) {
        qb.push(" AND sr.status::text = ");
        qb.push_bind(status.to_uppercase());
    }

    if let Some(search) = req.search.as_deref().map(str::trim).filter(|s| !s.is_empty()) {
        let pattern = format!("%{search}%");
        qb.push(" AND (sr.spl_number ILIKE ");
        qb.push_bind(pattern.clone());
        qb.push(" OR e.employee_code ILIKE ");
        qb.push_bind(pattern.clone());
        qb.push(" OR e.full_name ILIKE ");
        qb.push_bind(pattern.clone());
        qb.push(" OR sr.reason ILIKE ");
        qb.push_bind(pattern);
        qb.push(")");
    }

    qb.push(" ORDER BY sr.overtime_date ASC, sr.spl_number ASC, e.employee_code ASC");

    let db_rows = qb
        .build()
        .fetch_all(&mut *tx)
        .await
        .map_err(|e| AppError::Database(format!("Gagal membaca data transaksi lembur: {e}")))?;

    tx.commit()
        .await
        .map_err(|e| AppError::Database(format!("Gagal menutup transaksi read-only: {e}")))?;

    let mut export_rows = Vec::with_capacity(db_rows.len());
    let empty_holidays = HashSet::new();

    for row in db_rows {
        let spl_number: String = row.try_get("spl_number").map_err(map_col_err)?;
        let overtime_date_val: NaiveDate = row.try_get("overtime_date").map_err(map_col_err)?;
        let overtime_date = overtime_date_val.format("%Y-%m-%d").to_string();
        let day_type_str: String = row.try_get("day_type").map_err(map_col_err)?;
        let scheme_str: String = row.try_get("overtime_scheme").map_err(map_col_err)?;
        let start_time: String = row.try_get("effective_start").map_err(map_col_err)?;
        let finish_time: String = row.try_get("effective_end").map_err(map_col_err)?;
        let break_min: i32 = row.try_get("effective_break_min").map_err(map_col_err)?;
        let is_no_break: bool = row.try_get("is_no_break").map_err(map_col_err)?;
        let has_manual_break_override: bool = row.try_get("has_manual_break_override").map_err(map_col_err)?;
        let meta: Option<Value> = row.try_get("calculation_meta_json").unwrap_or(None);

        let day_type = if day_type_str.eq_ignore_ascii_case("HOLIDAY") {
            DayType::Holiday
        } else {
            DayType::Regular
        };
        let scheme = if scheme_str.eq_ignore_ascii_case("FLAT") {
            OvertimeScheme::Flat
        } else {
            OvertimeScheme::Index
        };

        let fallback_calc = calculate_item(
            &OvertimeItemInput {
                employee_id: None,
                employee_name: None,
                overtime_date: Some(overtime_date.clone()),
                day_type: Some(day_type),
                overtime_scheme: scheme,
                start_time: start_time.clone(),
                finish_time: finish_time.clone(),
                is_no_break,
                has_manual_break_override,
                break_hours_input: None,
                break_minutes_input: Some(break_min.max(0) as u32),
                used_monthly_hours: Decimal::ZERO,
            },
            None,
            None,
            &empty_holidays,
        )
        .ok();

        let (gross, brk, actual, i15, i2, i3, i4, tot) =
            resolve_numeric_metrics(meta.as_ref(), fallback_calc.as_ref(), &row);

        export_rows.push(ExportRow {
            spl_number,
            overtime_date,
            day_type: day_type_str.to_uppercase(),
            employee_code: row.try_get("employee_code").map_err(map_col_err)?,
            full_name: row.try_get("full_name").map_err(map_col_err)?,
            position: row.try_get("position").map_err(map_col_err)?,
            section: row.try_get("department_code").map_err(map_col_err)?,
            group_shift: row.try_get("group_shift").map_err(map_col_err)?,
            overtime_scheme: scheme_str.to_uppercase(),
            start_time,
            finish_time,
            is_no_break,
            gross_hours: gross,
            break_hours: brk,
            actual_hours: actual,
            idx_1_5x: i15,
            idx_2x: i2,
            idx_3x: i3,
            idx_4x: i4,
            total_index: tot,
            reason: row.try_get("reason").map_err(map_col_err)?,
            notes: row.try_get("notes").unwrap_or_default(),
            status: row.try_get("status").map_err(map_col_err)?,
        });
    }

    let now_wib = Utc::now().with_timezone(&Jakarta);
    let safe_dept = sanitize_filename_part(&dept_label);
    let file_name = truncate_filename(
        &format!(
            "SPL - {} ({} s.d. {}).xlsx",
            safe_dept,
            start_date.format("%Y-%m-%d"),
            end_date.format("%Y-%m-%d")
        ),
        140,
    );

    let metadata = ExportMetadata {
        exported_at_wib: now_wib.format("%Y-%m-%d %H:%M:%S WIB").to_string(),
        exported_by: req
            .exported_by
            .clone()
            .filter(|s| !s.trim().is_empty())
            .unwrap_or_else(|| "System Engine".to_string()),
        filter_status: req
            .status
            .clone()
            .filter(|s| !s.trim().is_empty())
            .unwrap_or_else(|| "Semua Status".to_string()),
        filter_section: dept_label,
        filter_date_range: format!(
            "{} s/d {}",
            start_date.format("%Y-%m-%d"),
            end_date.format("%Y-%m-%d")
        ),
        filter_period,
        filter_employee: "Semua Karyawan".to_string(),
        filter_search: req
            .search
            .clone()
            .filter(|s| !s.trim().is_empty())
            .unwrap_or_else(|| "-".to_string()),
        file_name,
    };

    Ok((export_rows, metadata))
}

fn map_col_err(err: sqlx::Error) -> AppError {
    AppError::Database(format!("Gagal membaca kolom query export PostgreSQL: {err}"))
}

fn resolve_numeric_metrics(
    meta: Option<&Value>,
    calc: Option<&crate::models::OvertimeCalculation>,
    row: &sqlx::postgres::PgRow,
) -> (
    Decimal,
    Decimal,
    Decimal,
    Decimal,
    Decimal,
    Decimal,
    Decimal,
    Decimal,
) {
    let db_actual: Decimal = row
        .try_get::<Option<Decimal>, _>("effective_hours")
        .unwrap_or(None)
        .unwrap_or(Decimal::ZERO);

    if let Some(m) = meta {
        let parse_field = |key: &str, fallback: Decimal| -> Decimal {
            match m.get(key) {
                Some(Value::String(s)) => s.parse::<Decimal>().unwrap_or(fallback),
                Some(Value::Number(n)) => n.to_string().parse::<Decimal>().unwrap_or(fallback),
                _ => fallback,
            }
        };

        let fallback_gross = calc.map_or(db_actual, |c| c.gross_hours);
        let fallback_brk = calc.map_or(Decimal::ZERO, |c| c.break_hours);
        let fallback_actual = calc.map_or(db_actual, |c| c.actual_hours);
        let fallback_15 = calc.map_or(Decimal::ZERO, |c| c.idx_1_5x);
        let fallback_2 = calc.map_or(Decimal::ZERO, |c| c.idx_2x);
        let fallback_3 = calc.map_or(Decimal::ZERO, |c| c.idx_3x);
        let fallback_4 = calc.map_or(Decimal::ZERO, |c| c.idx_4x);
        let fallback_tot = calc.map_or(Decimal::ZERO, |c| c.total_index);

        return (
            parse_field("gross_hours", fallback_gross),
            parse_field("break_hours", fallback_brk),
            parse_field("actual_hours", fallback_actual),
            parse_field("idx_1_5x", fallback_15),
            parse_field("idx_2x", fallback_2),
            parse_field("idx_3x", fallback_3),
            parse_field("idx_4x", fallback_4),
            parse_field("total_index", fallback_tot),
        );
    }

    if let Some(c) = calc {
        return (
            c.gross_hours,
            c.break_hours,
            c.actual_hours,
            c.idx_1_5x,
            c.idx_2x,
            c.idx_3x,
            c.idx_4x,
            c.total_index,
        );
    }

    (
        db_actual,
        Decimal::ZERO,
        db_actual,
        Decimal::ZERO,
        Decimal::ZERO,
        Decimal::ZERO,
        Decimal::ZERO,
        Decimal::ZERO,
    )
}

/// Bangun workbook XLSX 2 worksheet ("Transaksi Lembur" 24 kolom + "Info Filter") sesuai MIGRATION_SPEC.md.
pub fn build_export_workbook(
    rows: &[ExportRow],
    meta: &ExportMetadata,
) -> Result<Vec<u8>, AppError> {
    let mut workbook = Workbook::new();

    // Format sesuai token SIG Red (#F4313F) dari docs/DESIGN_TOKENS.md
    let header_fmt = Format::new()
        .set_bold()
        .set_background_color(Color::RGB(0xF4313F))
        .set_font_color(Color::White)
        .set_align(FormatAlign::Center)
        .set_align(FormatAlign::VerticalCenter)
        .set_border(FormatBorder::Thin);

    let text_fmt = Format::new().set_border(FormatBorder::Thin);
    let center_fmt = Format::new()
        .set_align(FormatAlign::Center)
        .set_border(FormatBorder::Thin);
    let int_fmt = Format::new()
        .set_num_format("0")
        .set_align(FormatAlign::Center)
        .set_border(FormatBorder::Thin);
    let dec2_fmt = Format::new()
        .set_num_format("0.00")
        .set_align(FormatAlign::Right)
        .set_border(FormatBorder::Thin);
    let dec1_fmt = Format::new()
        .set_num_format("0.0")
        .set_align(FormatAlign::Right)
        .set_border(FormatBorder::Thin);

    let total_label_fmt = Format::new()
        .set_bold()
        .set_background_color(Color::RGB(0xF2F2F2))
        .set_border(FormatBorder::Thin);
    let total_dec2_fmt = Format::new()
        .set_bold()
        .set_background_color(Color::RGB(0xF2F2F2))
        .set_num_format("0.00")
        .set_align(FormatAlign::Right)
        .set_border(FormatBorder::Thin);
    let total_dec1_fmt = Format::new()
        .set_bold()
        .set_background_color(Color::RGB(0xF2F2F2))
        .set_num_format("0.0")
        .set_align(FormatAlign::Right)
        .set_border(FormatBorder::Thin);

    // Worksheet 1: Transaksi Lembur (24 kolom sesuai MIGRATION_SPEC.md Bagian 5.2)
    let ws1 = workbook.add_worksheet();
    ws1.set_name("Transaksi Lembur")
        .map_err(|e| AppError::Export(format!("Gagal menamai worksheet 1: {e}")))?;
    ws1.set_freeze_panes(1, 0)
        .map_err(|e| AppError::Export(format!("Gagal freeze header worksheet 1: {e}")))?;

    let headers: [(&str, f64); 24] = [
        ("No", 6.0),
        ("SPL ID", 18.0),
        ("Tanggal Lembur", 15.0),
        ("Tipe Hari", 12.0),
        ("NIK", 12.0),
        ("Nama Karyawan", 24.0),
        ("Jabatan", 18.0),
        ("Section", 14.0),
        ("Shift", 12.0),
        ("Skema", 10.0),
        ("Jam Mulai", 11.0),
        ("Jam Selesai", 11.0),
        ("No Break", 10.0),
        ("Gross (Jam)", 13.0),
        ("Break (Jam)", 13.0),
        ("Net Jam", 11.0),
        ("Idx 1.5x", 11.0),
        ("Idx 2x", 11.0),
        ("Idx 3x", 11.0),
        ("Idx 4x", 11.0),
        ("Total Index", 13.0),
        ("Alasan Lembur", 30.0),
        ("Remark", 22.0),
        ("Status", 18.0),
    ];

    for (col_idx, (title, width)) in headers.iter().enumerate() {
        let col = col_idx as u16;
        ws1.write_string_with_format(0, col, *title, &header_fmt)
            .map_err(|e| AppError::Export(format!("Gagal menulis header kolom: {e}")))?;
        ws1.set_column_width(col, *width)
            .map_err(|e| AppError::Export(format!("Gagal mengatur lebar kolom: {e}")))?;
    }

    let mut sum_gross = Decimal::ZERO;
    let mut sum_break = Decimal::ZERO;
    let mut sum_net = Decimal::ZERO;
    let mut sum_1_5x = Decimal::ZERO;
    let mut sum_2x = Decimal::ZERO;
    let mut sum_3x = Decimal::ZERO;
    let mut sum_4x = Decimal::ZERO;
    let mut sum_total_index = Decimal::ZERO;

    for (idx, item) in rows.iter().enumerate() {
        let row_num = (idx + 1) as u32;

        sum_gross += item.gross_hours;
        sum_break += item.break_hours;
        sum_net += item.actual_hours;
        sum_1_5x += item.idx_1_5x;
        sum_2x += item.idx_2x;
        sum_3x += item.idx_3x;
        sum_4x += item.idx_4x;
        sum_total_index += item.total_index;

        ws1.write_number_with_format(row_num, 0, (idx + 1) as f64, &int_fmt)
            .map_err(map_xlsx_err)?;
        ws1.write_string_with_format(row_num, 1, &item.spl_number, &center_fmt)
            .map_err(map_xlsx_err)?;
        ws1.write_string_with_format(row_num, 2, &item.overtime_date, &center_fmt)
            .map_err(map_xlsx_err)?;
        ws1.write_string_with_format(row_num, 3, &item.day_type, &center_fmt)
            .map_err(map_xlsx_err)?;
        // NIK disimpan sebagai string untuk menjaga nol di depan
        ws1.write_string_with_format(row_num, 4, &item.employee_code, &center_fmt)
            .map_err(map_xlsx_err)?;
        ws1.write_string_with_format(row_num, 5, &item.full_name, &text_fmt)
            .map_err(map_xlsx_err)?;
        ws1.write_string_with_format(row_num, 6, &item.position, &text_fmt)
            .map_err(map_xlsx_err)?;
        ws1.write_string_with_format(row_num, 7, &item.section, &center_fmt)
            .map_err(map_xlsx_err)?;
        ws1.write_string_with_format(row_num, 8, &item.group_shift, &center_fmt)
            .map_err(map_xlsx_err)?;
        ws1.write_string_with_format(row_num, 9, &item.overtime_scheme, &center_fmt)
            .map_err(map_xlsx_err)?;
        ws1.write_string_with_format(row_num, 10, &item.start_time, &center_fmt)
            .map_err(map_xlsx_err)?;
        ws1.write_string_with_format(row_num, 11, &item.finish_time, &center_fmt)
            .map_err(map_xlsx_err)?;
        ws1.write_string_with_format(
            row_num,
            12,
            if item.is_no_break { "Ya" } else { "Tidak" },
            &center_fmt,
        )
        .map_err(map_xlsx_err)?;

        write_dec_dp2(ws1, row_num, 13, item.gross_hours, &dec2_fmt)?;
        write_dec_dp2(ws1, row_num, 14, item.break_hours, &dec2_fmt)?;
        write_dec_dp1(ws1, row_num, 15, item.actual_hours, &dec1_fmt)?;
        write_dec_dp2(ws1, row_num, 16, item.idx_1_5x, &dec2_fmt)?;
        write_dec_dp2(ws1, row_num, 17, item.idx_2x, &dec2_fmt)?;
        write_dec_dp2(ws1, row_num, 18, item.idx_3x, &dec2_fmt)?;
        write_dec_dp2(ws1, row_num, 19, item.idx_4x, &dec2_fmt)?;
        write_dec_dp2(ws1, row_num, 20, item.total_index, &dec2_fmt)?;

        ws1.write_string_with_format(row_num, 21, &item.reason, &text_fmt)
            .map_err(map_xlsx_err)?;
        ws1.write_string_with_format(row_num, 22, &item.notes, &text_fmt)
            .map_err(map_xlsx_err)?;
        ws1.write_string_with_format(row_num, 23, &item.status, &center_fmt)
            .map_err(map_xlsx_err)?;
    }

    // Baris penutup TOTAL (tepat 24 kolom A-X)
    let total_row = (rows.len() + 1) as u32;
    for col in 0..24u16 {
        ws1.write_string_with_format(total_row, col, "", &total_label_fmt)
            .map_err(map_xlsx_err)?;
    }
    ws1.write_string_with_format(total_row, 1, "TOTAL", &total_label_fmt)
        .map_err(map_xlsx_err)?;
    ws1.write_string_with_format(
        total_row,
        5,
        format!("{} Transaksi", rows.len()).as_str(),
        &total_label_fmt,
    )
    .map_err(map_xlsx_err)?;

    write_dec_dp2(ws1, total_row, 13, sum_gross, &total_dec2_fmt)?;
    write_dec_dp2(ws1, total_row, 14, sum_break, &total_dec2_fmt)?;
    write_dec_dp1(ws1, total_row, 15, sum_net, &total_dec1_fmt)?;
    write_dec_dp2(ws1, total_row, 16, sum_1_5x, &total_dec2_fmt)?;
    write_dec_dp2(ws1, total_row, 17, sum_2x, &total_dec2_fmt)?;
    write_dec_dp2(ws1, total_row, 18, sum_3x, &total_dec2_fmt)?;
    write_dec_dp2(ws1, total_row, 19, sum_4x, &total_dec2_fmt)?;
    write_dec_dp2(ws1, total_row, 20, sum_total_index, &total_dec2_fmt)?;

    // Worksheet 2: Info Filter (2 kolom, 12 baris sesuai MIGRATION_SPEC.md Bagian 5.2)
    let ws2 = workbook.add_worksheet();
    ws2.set_name("Info Filter")
        .map_err(|e| AppError::Export(format!("Gagal menamai worksheet 2: {e}")))?;
    ws2.set_column_width(0, 28.0).map_err(map_xlsx_err)?;
    ws2.set_column_width(1, 48.0).map_err(map_xlsx_err)?;

    let title_fmt = Format::new()
        .set_bold()
        .set_background_color(Color::RGB(0xF4313F))
        .set_font_color(Color::White)
        .set_border(FormatBorder::Thin);

    ws2.write_string_with_format(0, 0, "Laporan Export Transaksi Lembur (e-SPL)", &title_fmt)
        .map_err(map_xlsx_err)?;
    ws2.write_string_with_format(0, 1, "PT. KCC Glass Indonesia", &title_fmt)
        .map_err(map_xlsx_err)?;

    let info_rows: [(&str, String); 11] = [
        ("Tanggal Export", meta.exported_at_wib.clone()),
        ("Diexport Oleh", meta.exported_by.clone()),
        ("Filter Status", meta.filter_status.clone()),
        ("Filter Section", meta.filter_section.clone()),
        ("Filter Date Range", meta.filter_date_range.clone()),
        ("Filter Bulan / Tahun", meta.filter_period.clone()),
        ("Filter Karyawan", meta.filter_employee.clone()),
        ("Kata Kunci Pencarian", meta.filter_search.clone()),
        ("Total Baris Transaksi", rows.len().to_string()),
        (
            "Total Net Jam Lembur",
            format!("{:.1}", sum_net.round_dp_with_strategy(1, RoundingStrategy::MidpointAwayFromZero)),
        ),
        (
            "Total Index Lembur",
            format!("{:.2}", sum_total_index.round_dp_with_strategy(2, RoundingStrategy::MidpointAwayFromZero)),
        ),
    ];

    let label_key_fmt = Format::new()
        .set_bold()
        .set_background_color(Color::RGB(0xF7F7F7))
        .set_border(FormatBorder::Thin);

    for (idx, (key, val)) in info_rows.iter().enumerate() {
        let r = (idx + 1) as u32;
        ws2.write_string_with_format(r, 0, *key, &label_key_fmt)
            .map_err(map_xlsx_err)?;
        ws2.write_string_with_format(r, 1, val, &text_fmt)
            .map_err(map_xlsx_err)?;
    }

    workbook
        .save_to_buffer()
        .map_err(|e| AppError::Export(format!("Gagal menghasilkan buffer XLSX: {e}")))
}

fn write_dec_dp2(
    ws: &mut rust_xlsxwriter::Worksheet,
    row: u32,
    col: u16,
    value: Decimal,
    fmt: &Format,
) -> Result<(), AppError> {
    let rounded = value.round_dp_with_strategy(2, RoundingStrategy::MidpointAwayFromZero);
    ws.write_number_with_format(row, col, rounded.to_f64().unwrap_or(0.0), fmt)
        .map_err(map_xlsx_err)?;
    Ok(())
}

fn write_dec_dp1(
    ws: &mut rust_xlsxwriter::Worksheet,
    row: u32,
    col: u16,
    value: Decimal,
    fmt: &Format,
) -> Result<(), AppError> {
    let rounded = value.round_dp_with_strategy(1, RoundingStrategy::MidpointAwayFromZero);
    ws.write_number_with_format(row, col, rounded.to_f64().unwrap_or(0.0), fmt)
        .map_err(map_xlsx_err)?;
    Ok(())
}

fn map_xlsx_err(err: rust_xlsxwriter::XlsxError) -> AppError {
    AppError::Export(format!("Kesalahan rust_xlsxwriter: {err}"))
}

fn sanitize_filename_part(raw: &str) -> String {
    raw.chars()
        .map(|c| match c {
            '/' | '\\' | ':' | '*' | '?' | '"' | '<' | '>' | '|' | '\r' | '\n' => '-',
            _ => c,
        })
        .collect::<String>()
        .trim()
        .to_string()
}

fn truncate_filename(name: &str, max_chars: usize) -> String {
    if name.chars().count() <= max_chars {
        return name.to_string();
    }
    let ext = ".xlsx";
    let keep = max_chars.saturating_sub(ext.len());
    let prefix: String = name.chars().take(keep).collect();
    format!("{prefix}{ext}")
}

pub fn build_export_workbook_from_rows(
    req: ExportRowsRequest,
) -> Result<(Vec<u8>, String), AppError> {
    let now_wib = Utc::now().with_timezone(&Jakarta);
    let exported_at_wib = now_wib.format("%Y-%m-%d %H:%M:%S WIB").to_string();

    let rows: Vec<ExportRow> = req
        .rows
        .into_iter()
        .map(|r| ExportRow {
            spl_number: r.spl_number,
            overtime_date: r.overtime_date,
            day_type: r.day_type,
            employee_code: r.employee_code,
            full_name: r.full_name,
            position: r.position,
            section: r.section,
            group_shift: r.group_shift,
            overtime_scheme: r.overtime_scheme,
            start_time: r.start_time,
            finish_time: r.finish_time,
            is_no_break: r.is_no_break,
            gross_hours: r.gross_hours,
            break_hours: r.break_hours,
            actual_hours: r.actual_hours,
            idx_1_5x: r.idx_1_5x,
            idx_2x: r.idx_2x,
            idx_3x: r.idx_3x,
            idx_4x: r.idx_4x,
            total_index: r.total_index,
            reason: r.reason,
            notes: r.notes,
            status: r.status,
        })
        .collect();

    let raw_file_name = if req.metadata.file_name.trim().is_empty() {
        format!("SPL-Export_{}.xlsx", now_wib.format("%Y-%m-%d"))
    } else {
        sanitize_filename_part(&req.metadata.file_name)
    };
    let file_name = truncate_filename(&raw_file_name, 120);

    let meta = ExportMetadata {
        exported_at_wib,
        exported_by: if req.metadata.exported_by.trim().is_empty() {
            "System".to_string()
        } else {
            req.metadata.exported_by
        },
        filter_status: if req.metadata.filter_status.trim().is_empty() {
            "ALL".to_string()
        } else {
            req.metadata.filter_status
        },
        filter_section: if req.metadata.filter_section.trim().is_empty() {
            "ALL".to_string()
        } else {
            req.metadata.filter_section
        },
        filter_date_range: if req.metadata.filter_date_range.trim().is_empty() {
            "-".to_string()
        } else {
            req.metadata.filter_date_range
        },
        filter_period: if req.metadata.filter_period.trim().is_empty() {
            "-".to_string()
        } else {
            req.metadata.filter_period
        },
        filter_employee: if req.metadata.filter_employee.trim().is_empty() {
            "ALL".to_string()
        } else {
            req.metadata.filter_employee
        },
        filter_search: if req.metadata.filter_search.trim().is_empty() {
            "-".to_string()
        } else {
            req.metadata.filter_search
        },
        file_name: file_name.clone(),
    };

    let bytes = build_export_workbook(&rows, &meta)?;
    Ok((bytes, file_name))
}
