use std::collections::{HashMap, HashSet};

use chrono::{Datelike, NaiveDate, Utc, Weekday};
use chrono_tz::Asia::Jakarta;
use rust_decimal::{Decimal, RoundingStrategy};

use crate::models::{
    BatchSummary, CalculateRequest, CalculateResponse, CalculatedItemOutcome, CutoffPeriod, DayType,
    ItemValidationError, OvertimeCalculation, OvertimeItemInput, OvertimeScheme, ValidationWarning,
    WarningSeverity,
};

pub const TIMEZONE_ID: &str = "Asia/Jakarta";
pub const FLAT_MONTHLY_QUOTA_HOURS: i64 = 40;
pub const DAILY_REGULAR_SOFT_LIMIT_HOURS: i64 = 4;

#[derive(Clone, Debug, PartialEq, Eq)]
pub struct OvertimeValidationError {
    pub code: String,
    pub message: String,
    pub ui_error_popup: bool,
}

impl OvertimeValidationError {
    fn invalid_input(message: impl Into<String>) -> Self {
        Self {
            code: "INVALID_INPUT".to_string(),
            message: message.into(),
            ui_error_popup: true,
        }
    }

    fn invalid_time_range(message: impl Into<String>) -> Self {
        Self {
            code: "INVALID_TIME_RANGE".to_string(),
            message: message.into(),
            ui_error_popup: true,
        }
    }
}

/// Tanggal hari ini menurut zona waktu terkunci Asia/Jakarta (WIB).
pub fn current_date_wib() -> NaiveDate {
    Utc::now().with_timezone(&Jakarta).date_naive()
}

/// Parse daftar tanggal libur ("YYYY-MM-DD") ke HashSet untuk lookup cepat.
pub fn parse_holiday_set(holidays: &[String]) -> Result<HashSet<NaiveDate>, OvertimeValidationError> {
    let mut set = HashSet::with_capacity(holidays.len());
    for raw in holidays {
        let trimmed = raw.trim();
        if trimmed.is_empty() {
            continue;
        }
        let parsed = NaiveDate::parse_from_str(trimmed, "%Y-%m-%d").map_err(|_| {
            OvertimeValidationError::invalid_input(format!(
                "Format tanggal libur tidak valid (harus YYYY-MM-DD): '{trimmed}'"
            ))
        })?;
        set.insert(parsed);
    }
    Ok(set)
}

/// Parse waktu format 24 jam "HH:mm" menjadi menit sejak 00:00 (0..1439).
pub fn parse_hhmm(raw: &str) -> Result<u32, OvertimeValidationError> {
    let trimmed = raw.trim();
    let (h_str, m_str) = trimmed.split_once(':').ok_or_else(|| {
        OvertimeValidationError::invalid_input(format!(
            "Format waktu tidak valid (harus HH:mm): '{trimmed}'"
        ))
    })?;

    if m_str.len() != 2
        || !h_str.bytes().all(|b| b.is_ascii_digit())
        || !m_str.bytes().all(|b| b.is_ascii_digit())
    {
        return Err(OvertimeValidationError::invalid_input(format!(
            "Format waktu tidak valid (harus HH:mm): '{trimmed}'"
        )));
    }

    let hour: u32 = h_str.parse().map_err(|_| {
        OvertimeValidationError::invalid_input(format!("Jam tidak valid pada '{trimmed}'"))
    })?;
    let minute: u32 = m_str.parse().map_err(|_| {
        OvertimeValidationError::invalid_input(format!("Menit tidak valid pada '{trimmed}'"))
    })?;

    if hour > 23 || minute > 59 {
        return Err(OvertimeValidationError::invalid_input(format!(
            "Waktu di luar rentang 24 jam (00:00-23:59): '{trimmed}'"
        )));
    }

    Ok(hour * 60 + minute)
}

/// Parse tanggal lembur ("YYYY-MM-DD").
pub fn parse_overtime_date(raw: &str) -> Result<NaiveDate, OvertimeValidationError> {
    let trimmed = raw.trim();
    if trimmed.is_empty() {
        return Err(OvertimeValidationError::invalid_input(
            "Tanggal lembur wajib diisi.",
        ));
    }

    NaiveDate::parse_from_str(trimmed, "%Y-%m-%d").map_err(|_| {
        OvertimeValidationError::invalid_input(format!(
            "Format tanggal lembur tidak valid (harus YYYY-MM-DD): '{trimmed}'"
        ))
    })
}

/// Penentuan tipe hari otomatis (Sabtu/Minggu atau hari libur terdaftar => HOLIDAY).
pub fn resolve_day_type(
    date: NaiveDate,
    explicit: Option<DayType>,
    holidays: &HashSet<NaiveDate>,
) -> DayType {
    if let Some(day_type) = explicit {
        return day_type;
    }

    if matches!(date.weekday(), Weekday::Sat | Weekday::Sun) || holidays.contains(&date) {
        DayType::Holiday
    } else {
        DayType::Regular
    }
}

/// Hitung rentang periode cut-off payroll: tanggal 16 bulan lalu s/d 15 bulan target.
/// Jika tanggal referensi >= 16, periode otomatis bergeser ke bulan berikutnya.
pub fn get_cutoff_period(date: NaiveDate) -> CutoffPeriod {
    let mut period_year = date.year();
    let mut period_month = date.month();

    if date.day() >= 16 {
        if period_month == 12 {
            period_month = 1;
            period_year += 1;
        } else {
            period_month += 1;
        }
    }

    let (prev_year, prev_month) = if period_month == 1 {
        (period_year - 1, 12)
    } else {
        (period_year, period_month - 1)
    };

    CutoffPeriod {
        start_date: format!("{prev_year:04}-{prev_month:02}-16"),
        end_date: format!("{period_year:04}-{period_month:02}-15"),
        display_range: format!("16/{prev_month:02}/{prev_year:04} - 15/{period_month:02}/{period_year:04}"),
        period_year,
        period_month,
    }
}

/// Hitung rentang tanggal cut-off dari pasangan (year, month) eksplisit tanpa pergeseran hari.
pub fn get_cutoff_range_for_period(period_year: i32, period_month: u32) -> Result<(NaiveDate, NaiveDate), String> {
    if !(1..=12).contains(&period_month) {
        return Err("cutoff_month harus antara 1 dan 12.".to_string());
    }

    let (prev_year, prev_month) = if period_month == 1 {
        (period_year - 1, 12)
    } else {
        (period_year, period_month - 1)
    };

    let start = NaiveDate::from_ymd_opt(prev_year, prev_month, 16)
        .ok_or_else(|| "Gagal membentuk tanggal awal periode cut-off.".to_string())?;
    let end = NaiveDate::from_ymd_opt(period_year, period_month, 15)
        .ok_or_else(|| "Gagal membentuk tanggal akhir periode cut-off.".to_string())?;

    Ok((start, end))
}

fn round_dp2(val: Decimal) -> Decimal {
    val.round_dp_with_strategy(2, RoundingStrategy::MidpointAwayFromZero)
}

fn decimal_from_ratio(numerator: i64, denominator: i64) -> Decimal {
    Decimal::from(numerator) / Decimal::from(denominator)
}

fn determine_category(scheme: OvertimeScheme, day_type: DayType) -> (String, String) {
    match (scheme, day_type) {
        (OvertimeScheme::Index, DayType::Regular) => (
            "INDEX_REGULAR".to_string(),
            "Lembur Indeks Hari Kerja (1.5x jam ke-1, 2x jam berikutnya)".to_string(),
        ),
        (OvertimeScheme::Index, DayType::Holiday) => (
            "INDEX_HOLIDAY".to_string(),
            "Lembur Indeks Hari Libur (2x 8j, 3x jam ke-9, 4x jam ke-10..12)".to_string(),
        ),
        (OvertimeScheme::Flat, DayType::Regular) => (
            "FLAT_REGULAR".to_string(),
            "Lembur Flat Hari Kerja (Kuota maks 40 jam/periode)".to_string(),
        ),
        (OvertimeScheme::Flat, DayType::Holiday) => (
            "FLAT_HOLIDAY".to_string(),
            "Lembur Flat Hari Libur (Kuota maks 40 jam/periode)".to_string(),
        ),
    }
}

/// Kalkulasi lembur otoritatif per item karyawan sesuai docs/MIGRATION_SPEC.md.
pub fn calculate_item(
    input: &OvertimeItemInput,
    default_date: Option<&str>,
    default_day_type: Option<DayType>,
    holidays: &HashSet<NaiveDate>,
) -> Result<OvertimeCalculation, OvertimeValidationError> {
    let raw_date = input
        .overtime_date
        .as_deref()
        .or(default_date)
        .unwrap_or("");
    let overtime_date = parse_overtime_date(raw_date)?;
    let day_type = resolve_day_type(overtime_date, input.day_type.or(default_day_type), holidays);
    let cutoff_period = get_cutoff_period(overtime_date);

    let start_min = parse_hhmm(&input.start_time)?;
    let finish_min = parse_hhmm(&input.finish_time)?;

    // Keputusan Fase 0: jam mulai == jam selesai di tanggal yang sama DITOLAK sebagai INVALID.
    if start_min == finish_min {
        return Err(OvertimeValidationError::invalid_time_range(
            "Jam mulai dan jam selesai tidak boleh sama pada tanggal yang sama.",
        ));
    }

    if input.used_monthly_hours < Decimal::ZERO {
        return Err(OvertimeValidationError::invalid_input(
            "used_monthly_hours tidak boleh negatif.",
        ));
    }

    // Strict cross-midnight: hanya jika finish_min < start_min.
    let is_cross_midnight = finish_min < start_min;
    let finish_min_adj = if is_cross_midnight {
        finish_min + 1440
    } else {
        finish_min
    };

    let gross_min = (finish_min_adj - start_min) as i64;
    let gross_hours = round_dp2(decimal_from_ratio(gross_min, 60));

    let manual_break = if let Some(hours) = input.break_hours_input {
        if hours < Decimal::ZERO {
            return Err(OvertimeValidationError::invalid_input(
                "break_hours_input tidak boleh negatif.",
            ));
        }
        round_dp2(hours)
    } else if let Some(mins) = input.break_minutes_input {
        round_dp2(decimal_from_ratio(i64::from(mins), 60))
    } else {
        Decimal::ZERO
    };

    let break_hours = if input.is_no_break {
        Decimal::ZERO
    } else if day_type == DayType::Holiday && !input.has_manual_break_override {
        // Auto-break siang 12:00-13:00 [720..780] dan hari ke-2 36:00-37:00 [2160..2220]
        let ov1 = (finish_min_adj.min(780) as i64 - start_min.max(720) as i64).max(0);
        let ov2 = (finish_min_adj.min(2220) as i64 - start_min.max(2160) as i64).max(0);
        round_dp2(decimal_from_ratio(ov1 + ov2, 60))
    } else {
        manual_break
    };

    let raw_net_hours = (gross_hours - break_hours).max(Decimal::ZERO);

    // Half-hour floor berbasis rust_decimal: floor(raw_net_hours * 2) / 2
    let two = Decimal::from(2);
    let actual_hours = (raw_net_hours * two).floor() / two;

    let (idx_1_5x, idx_2x, idx_3x, idx_4x, total_index) = match (input.overtime_scheme, day_type) {
        (OvertimeScheme::Flat, _) => (
            Decimal::ZERO,
            Decimal::ZERO,
            Decimal::ZERO,
            Decimal::ZERO,
            Decimal::ZERO,
        ),
        (OvertimeScheme::Index, DayType::Regular) => {
            let one = Decimal::ONE;
            let i15 = actual_hours.min(one);
            let i2 = (actual_hours - one).max(Decimal::ZERO);
            let total = round_dp2((i15 * Decimal::new(15, 1)) + (i2 * Decimal::from(2)));
            (round_dp2(i15), round_dp2(i2), Decimal::ZERO, Decimal::ZERO, total)
        }
        (OvertimeScheme::Index, DayType::Holiday) => {
            let eight = Decimal::from(8);
            let nine = Decimal::from(9);
            let three = Decimal::from(3);
            let i2 = actual_hours.min(eight);
            let i3 = (actual_hours - eight).min(Decimal::ONE).max(Decimal::ZERO);
            let i4 = (actual_hours - nine).min(three).max(Decimal::ZERO);
            let total = round_dp2(
                (i2 * Decimal::from(2)) + (i3 * Decimal::from(3)) + (i4 * Decimal::from(4)),
            );
            (
                Decimal::ZERO,
                round_dp2(i2),
                round_dp2(i3),
                round_dp2(i4),
                total,
            )
        }
    };

    let accumulated_hours = input.used_monthly_hours + actual_hours;
    let quota_limit = Decimal::from(FLAT_MONTHLY_QUOTA_HOURS);
    let quota_exceeded =
        input.overtime_scheme == OvertimeScheme::Flat && accumulated_hours > quota_limit;
    let submission_blocked = quota_exceeded;

    let mut warnings = Vec::new();
    if quota_exceeded {
        warnings.push(ValidationWarning {
            code: "FLAT_QUOTA_EXCEEDED".to_string(),
            severity: WarningSeverity::Error,
            message: format!(
                "Akumulasi lembur FLAT ({accumulated_hours:.1} jam) melebihi batas kuota {FLAT_MONTHLY_QUOTA_HOURS}.0 jam pada periode cut-off {}.",
                cutoff_period.display_range
            ),
        });
    }
    if day_type == DayType::Regular && actual_hours > Decimal::from(DAILY_REGULAR_SOFT_LIMIT_HOURS)
    {
        warnings.push(ValidationWarning {
            code: "DAILY_LIMIT_EXCEEDED".to_string(),
            severity: WarningSeverity::Warning,
            message: format!(
                "Jam lembur hari kerja ({actual_hours:.1} jam) melebihi batas regulasi harian {DAILY_REGULAR_SOFT_LIMIT_HOURS} jam/hari."
            ),
        });
    }
    if input.overtime_scheme == OvertimeScheme::Index
        && day_type == DayType::Holiday
        && actual_hours > Decimal::from(12)
    {
        warnings.push(ValidationWarning {
            code: "HOLIDAY_CAP_REACHED".to_string(),
            severity: WarningSeverity::Info,
            message: "Jam lembur hari libur melebihi 12 jam; pengali idx_4x dibatasi maksimal 3 jam (total index maks 31.00).".to_string(),
        });
    }
    if actual_hours == Decimal::ZERO {
        warnings.push(ValidationWarning {
            code: "ZERO_ACTUAL_HOURS".to_string(),
            severity: WarningSeverity::Warning,
            message: "Durasi bersih setelah potongan istirahat kurang dari 30 menit sehingga dibulatkan ke 0.0 jam.".to_string(),
        });
    }

    let (overtime_category, overtime_category_label) =
        determine_category(input.overtime_scheme, day_type);

    Ok(OvertimeCalculation {
        valid: true,
        employee_id: input.employee_id.clone(),
        overtime_date: overtime_date.format("%Y-%m-%d").to_string(),
        day_type,
        overtime_scheme: input.overtime_scheme,
        overtime_category,
        overtime_category_label,
        cutoff_period,
        is_cross_midnight,
        gross_hours,
        break_hours,
        raw_net_hours,
        actual_hours,
        idx_1_5x,
        idx_2x,
        idx_3x,
        idx_4x,
        total_index,
        hourly_rate: Decimal::ZERO,
        estimated_cost: Decimal::ZERO,
        accumulated_hours,
        quota_exceeded,
        submission_blocked,
        warnings,
    })
}

/// Kalkulasi batch array item lembur sekaligus mendeteksi duplikasi jam pada tanggal sama di dalam payload.
pub fn calculate_batch(request: &CalculateRequest) -> Result<CalculateResponse, OvertimeValidationError> {
    let holidays = parse_holiday_set(&request.holidays)?;
    let mut outcomes = Vec::with_capacity(request.items.len());
    let mut errors = Vec::new();
    let mut seen_slots: HashMap<(String, NaiveDate), Vec<(u32, u32)>> = HashMap::new();

    let mut valid_items = 0usize;
    let mut sum_gross = Decimal::ZERO;
    let mut sum_break = Decimal::ZERO;
    let mut sum_actual = Decimal::ZERO;
    let mut sum_total_index = Decimal::ZERO;
    let mut has_quota_block = false;

    for (index, item) in request.items.iter().enumerate() {
        match calculate_item(
            item,
            request.overtime_date.as_deref(),
            request.day_type,
            &holidays,
        ) {
            Ok(calc) => {
                let mut duplicate_err: Option<ItemValidationError> = None;

                if let Some(emp_id) = &item.employee_id {
                    if let (Ok(date), Ok(s_min), Ok(f_min)) = (
                        parse_overtime_date(&calc.overtime_date),
                        parse_hhmm(&item.start_time),
                        parse_hhmm(&item.finish_time),
                    ) {
                        let f_adj = if f_min < s_min { f_min + 1440 } else { f_min };
                        let slots = seen_slots.entry((emp_id.clone(), date)).or_default();
                        let overlaps = slots
                            .iter()
                            .any(|&(prev_s, prev_f)| s_min < prev_f && prev_s < f_adj);
                        if overlaps {
                            duplicate_err = Some(ItemValidationError {
                                index,
                                employee_id: Some(emp_id.clone()),
                                valid: false,
                                error_code: "DUPLICATE_OVERTIME_SLOT".to_string(),
                                message: format!(
                                    "Karyawan {emp_id} memiliki jadwal lembur yang sama atau bertumpuk pada tanggal {}.",
                                    calc.overtime_date
                                ),
                                ui_error_popup: true,
                            });
                        } else {
                            slots.push((s_min, f_adj));
                        }
                    }
                }

                if let Some(err) = duplicate_err {
                    errors.push(err.clone());
                    outcomes.push(CalculatedItemOutcome::Error(err));
                } else {
                    valid_items += 1;
                    sum_gross += calc.gross_hours;
                    sum_break += calc.break_hours;
                    sum_actual += calc.actual_hours;
                    sum_total_index += calc.total_index;
                    if calc.submission_blocked {
                        has_quota_block = true;
                    }
                    outcomes.push(CalculatedItemOutcome::Success(calc));
                }
            }
            Err(err) => {
                let item_err = ItemValidationError {
                    index,
                    employee_id: item.employee_id.clone(),
                    valid: false,
                    error_code: err.code,
                    message: err.message,
                    ui_error_popup: err.ui_error_popup,
                };
                errors.push(item_err.clone());
                outcomes.push(CalculatedItemOutcome::Error(item_err));
            }
        }
    }

    let invalid_items = errors.len();
    let valid = invalid_items == 0 && !request.items.is_empty();

    Ok(CalculateResponse {
        valid,
        timezone: TIMEZONE_ID,
        ui_error_popup: invalid_items > 0 || has_quota_block,
        items: outcomes,
        errors,
        summary: BatchSummary {
            total_items: request.items.len(),
            valid_items,
            invalid_items,
            has_blocking_errors: invalid_items > 0 || has_quota_block,
            sum_gross_hours: round_dp2(sum_gross),
            sum_break_hours: round_dp2(sum_break),
            sum_actual_hours: sum_actual,
            sum_total_index: round_dp2(sum_total_index),
        },
    })
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn unit_parse_hhmm_validates_strict_24h_bounds() {
        assert_eq!(parse_hhmm("00:00").unwrap(), 0);
        assert_eq!(parse_hhmm("17:30").unwrap(), 1050);
        assert_eq!(parse_hhmm("23:59").unwrap(), 1439);
        assert!(parse_hhmm("24:00").is_err());
        assert!(parse_hhmm("25:99").is_err());
        assert!(parse_hhmm("17:5").is_err());
    }

    #[test]
    fn unit_same_start_and_finish_returns_invalid_time_range() {
        let holidays = HashSet::new();
        let item = OvertimeItemInput {
            employee_id: Some("100142".to_string()),
            employee_name: None,
            overtime_date: Some("2026-12-08".to_string()),
            day_type: Some(DayType::Regular),
            overtime_scheme: OvertimeScheme::Index,
            start_time: "17:00".to_string(),
            finish_time: "17:00".to_string(),
            is_no_break: true,
            has_manual_break_override: false,
            break_hours_input: None,
            break_minutes_input: None,
            used_monthly_hours: Decimal::ZERO,
        };
        let err = calculate_item(&item, None, None, &holidays).unwrap_err();
        assert_eq!(err.code, "INVALID_TIME_RANGE");
        assert!(err.ui_error_popup);
    }

    #[test]
    fn unit_daily_regular_over_four_hours_emits_soft_warning_without_blocking() {
        let holidays = HashSet::new();
        let item = OvertimeItemInput {
            employee_id: Some("100142".to_string()),
            employee_name: None,
            overtime_date: Some("2026-12-08".to_string()),
            day_type: Some(DayType::Regular),
            overtime_scheme: OvertimeScheme::Index,
            start_time: "17:00".to_string(),
            finish_time: "22:00".to_string(),
            is_no_break: true,
            has_manual_break_override: false,
            break_hours_input: None,
            break_minutes_input: None,
            used_monthly_hours: Decimal::ZERO,
        };
        let res = calculate_item(&item, None, None, &holidays).unwrap();
        assert!(res.valid);
        assert!(!res.submission_blocked);
        assert!(res
            .warnings
            .iter()
            .any(|w| w.code == "DAILY_LIMIT_EXCEEDED"));
    }
}
