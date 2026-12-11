use rust_decimal::Decimal;
use serde::{Deserialize, Deserializer, Serialize, Serializer};

#[derive(Clone, Copy, Debug, PartialEq, Eq, Serialize, Deserialize)]
#[serde(rename_all = "SCREAMING_SNAKE_CASE")]
pub enum DayType {
    Regular,
    Holiday,
}

#[derive(Clone, Copy, Debug, PartialEq, Eq, Serialize, Deserialize)]
#[serde(rename_all = "SCREAMING_SNAKE_CASE")]
pub enum OvertimeScheme {
    Index,
    Flat,
}

#[derive(Clone, Copy, Debug, PartialEq, Eq, Serialize, Deserialize)]
#[serde(rename_all = "SCREAMING_SNAKE_CASE")]
pub enum WarningSeverity {
    Info,
    Warning,
    Error,
}

#[derive(Clone, Debug, PartialEq, Eq, Serialize, Deserialize)]
pub struct CutoffPeriod {
    pub start_date: String,
    pub end_date: String,
    pub display_range: String,
    pub period_year: i32,
    pub period_month: u32,
}

#[derive(Clone, Debug, PartialEq, Eq, Serialize, Deserialize)]
pub struct ValidationWarning {
    pub code: String,
    pub severity: WarningSeverity,
    pub message: String,
}

#[derive(Clone, Debug, Deserialize)]
pub struct CalculateRequest {
    pub overtime_date: Option<String>,
    pub day_type: Option<DayType>,
    #[serde(default)]
    pub holidays: Vec<String>,
    pub items: Vec<OvertimeItemInput>,
}

#[derive(Clone, Debug, Deserialize)]
pub struct OvertimeItemInput {
    #[serde(default, deserialize_with = "deserialize_optional_id_as_string")]
    pub employee_id: Option<String>,
    pub employee_name: Option<String>,
    pub overtime_date: Option<String>,
    pub day_type: Option<DayType>,
    pub overtime_scheme: OvertimeScheme,
    pub start_time: String,
    pub finish_time: String,
    #[serde(default)]
    pub is_no_break: bool,
    #[serde(default)]
    pub has_manual_break_override: bool,
    pub break_hours_input: Option<Decimal>,
    pub break_minutes_input: Option<u32>,
    #[serde(default)]
    pub used_monthly_hours: Decimal,
}

#[derive(Clone, Debug, Serialize)]
pub struct OvertimeCalculation {
    pub valid: bool,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub employee_id: Option<String>,
    pub overtime_date: String,
    pub day_type: DayType,
    pub overtime_scheme: OvertimeScheme,
    pub overtime_category: String,
    pub overtime_category_label: String,
    pub cutoff_period: CutoffPeriod,
    pub is_cross_midnight: bool,
    #[serde(serialize_with = "serialize_dp2")]
    pub gross_hours: Decimal,
    #[serde(serialize_with = "serialize_dp2")]
    pub break_hours: Decimal,
    #[serde(serialize_with = "serialize_dp2")]
    pub raw_net_hours: Decimal,
    #[serde(serialize_with = "serialize_dp1")]
    pub actual_hours: Decimal,
    #[serde(serialize_with = "serialize_dp2")]
    pub idx_1_5x: Decimal,
    #[serde(serialize_with = "serialize_dp2")]
    pub idx_2x: Decimal,
    #[serde(serialize_with = "serialize_dp2")]
    pub idx_3x: Decimal,
    #[serde(serialize_with = "serialize_dp2")]
    pub idx_4x: Decimal,
    #[serde(serialize_with = "serialize_dp2")]
    pub total_index: Decimal,
    #[serde(serialize_with = "serialize_dp2")]
    pub hourly_rate: Decimal,
    #[serde(serialize_with = "serialize_dp2")]
    pub estimated_cost: Decimal,
    #[serde(serialize_with = "serialize_dp1")]
    pub accumulated_hours: Decimal,
    pub quota_exceeded: bool,
    pub submission_blocked: bool,
    pub warnings: Vec<ValidationWarning>,
}

#[derive(Clone, Debug, Serialize)]
pub struct ItemValidationError {
    pub index: usize,
    #[serde(skip_serializing_if = "Option::is_none")]
    pub employee_id: Option<String>,
    pub valid: bool,
    pub error_code: String,
    pub message: String,
    pub ui_error_popup: bool,
}

#[derive(Clone, Debug, Serialize)]
#[serde(untagged)]
pub enum CalculatedItemOutcome {
    Success(OvertimeCalculation),
    Error(ItemValidationError),
}

#[derive(Clone, Debug, Serialize)]
pub struct BatchSummary {
    pub total_items: usize,
    pub valid_items: usize,
    pub invalid_items: usize,
    pub has_blocking_errors: bool,
    #[serde(serialize_with = "serialize_dp2")]
    pub sum_gross_hours: Decimal,
    #[serde(serialize_with = "serialize_dp2")]
    pub sum_break_hours: Decimal,
    #[serde(serialize_with = "serialize_dp1")]
    pub sum_actual_hours: Decimal,
    #[serde(serialize_with = "serialize_dp2")]
    pub sum_total_index: Decimal,
}

#[derive(Clone, Debug, Serialize)]
pub struct CalculateResponse {
    pub valid: bool,
    pub timezone: &'static str,
    pub ui_error_popup: bool,
    pub items: Vec<CalculatedItemOutcome>,
    pub errors: Vec<ItemValidationError>,
    pub summary: BatchSummary,
}

#[derive(Clone, Debug, Deserialize)]
pub struct ExportRequest {
    #[serde(default, deserialize_with = "deserialize_opt_i32")]
    pub cutoff_year: Option<i32>,
    #[serde(default, deserialize_with = "deserialize_opt_u32")]
    pub cutoff_month: Option<u32>,
    pub start_date: Option<String>,
    pub end_date: Option<String>,
    #[serde(default, deserialize_with = "deserialize_opt_i64")]
    pub department_id: Option<i64>,
    pub status: Option<String>,
    pub exported_by: Option<String>,
    pub search: Option<String>,
}

#[derive(Clone, Debug, Deserialize)]
pub struct ExportRowInput {
    pub spl_number: String,
    pub overtime_date: String,
    pub day_type: String,
    pub employee_code: String,
    pub full_name: String,
    #[serde(default)]
    pub position: String,
    #[serde(default)]
    pub section: String,
    #[serde(default)]
    pub group_shift: String,
    #[serde(default)]
    pub overtime_scheme: String,
    pub start_time: String,
    pub finish_time: String,
    #[serde(default)]
    pub is_no_break: bool,
    #[serde(default)]
    pub gross_hours: Decimal,
    #[serde(default)]
    pub break_hours: Decimal,
    #[serde(default)]
    pub actual_hours: Decimal,
    #[serde(default)]
    pub idx_1_5x: Decimal,
    #[serde(default)]
    pub idx_2x: Decimal,
    #[serde(default)]
    pub idx_3x: Decimal,
    #[serde(default)]
    pub idx_4x: Decimal,
    #[serde(default)]
    pub total_index: Decimal,
    #[serde(default)]
    pub reason: String,
    #[serde(default)]
    pub notes: String,
    #[serde(default)]
    pub status: String,
}

#[derive(Clone, Debug, Deserialize)]
pub struct ExportMetadataInput {
    #[serde(default)]
    pub exported_by: String,
    #[serde(default)]
    pub filter_status: String,
    #[serde(default)]
    pub filter_section: String,
    #[serde(default)]
    pub filter_date_range: String,
    #[serde(default)]
    pub filter_period: String,
    #[serde(default)]
    pub filter_employee: String,
    #[serde(default)]
    pub filter_search: String,
    #[serde(default)]
    pub file_name: String,
}

#[derive(Clone, Debug, Deserialize)]
pub struct ExportRowsRequest {
    pub rows: Vec<ExportRowInput>,
    pub metadata: ExportMetadataInput,
}

fn serialize_dp2<S>(value: &Decimal, serializer: S) -> Result<S::Ok, S::Error>
where
    S: Serializer,
{
    serializer.serialize_str(&format!("{value:.2}"))
}

fn serialize_dp1<S>(value: &Decimal, serializer: S) -> Result<S::Ok, S::Error>
where
    S: Serializer,
{
    serializer.serialize_str(&format!("{value:.1}"))
}

fn deserialize_optional_id_as_string<'de, D>(
    deserializer: D,
) -> Result<Option<String>, D::Error>
where
    D: Deserializer<'de>,
{
    let val = Option::<serde_json::Value>::deserialize(deserializer)?;
    match val {
        None | Some(serde_json::Value::Null) => Ok(None),
        Some(serde_json::Value::String(s)) => {
            let trimmed = s.trim();
            if trimmed.is_empty() {
                Ok(None)
            } else {
                Ok(Some(trimmed.to_string()))
            }
        }
        Some(serde_json::Value::Number(n)) => Ok(Some(n.to_string())),
        Some(other) => Err(serde::de::Error::custom(format!(
            "employee_id harus berupa string atau angka, ditemukan: {other}"
        ))),
    }
}

fn deserialize_opt_i32<'de, D>(deserializer: D) -> Result<Option<i32>, D::Error>
where
    D: Deserializer<'de>,
{
    let val = Option::<serde_json::Value>::deserialize(deserializer)?;
    match val {
        None | Some(serde_json::Value::Null) => Ok(None),
        Some(serde_json::Value::Number(n)) => n
            .as_i64()
            .and_then(|v| i32::try_from(v).ok())
            .map(Some)
            .ok_or_else(|| serde::de::Error::custom("nilai integer i32 tidak valid")),
        Some(serde_json::Value::String(s)) => {
            let trimmed = s.trim();
            if trimmed.is_empty() {
                Ok(None)
            } else {
                trimmed
                    .parse::<i32>()
                    .map(Some)
                    .map_err(|_| serde::de::Error::custom(format!("angka tidak valid: {trimmed}")))
            }
        }
        Some(other) => Err(serde::de::Error::custom(format!("nilai tidak valid: {other}"))),
    }
}

fn deserialize_opt_u32<'de, D>(deserializer: D) -> Result<Option<u32>, D::Error>
where
    D: Deserializer<'de>,
{
    let val = Option::<serde_json::Value>::deserialize(deserializer)?;
    match val {
        None | Some(serde_json::Value::Null) => Ok(None),
        Some(serde_json::Value::Number(n)) => n
            .as_u64()
            .and_then(|v| u32::try_from(v).ok())
            .map(Some)
            .ok_or_else(|| serde::de::Error::custom("nilai integer u32 tidak valid")),
        Some(serde_json::Value::String(s)) => {
            let trimmed = s.trim();
            if trimmed.is_empty() {
                Ok(None)
            } else {
                trimmed
                    .parse::<u32>()
                    .map(Some)
                    .map_err(|_| serde::de::Error::custom(format!("angka tidak valid: {trimmed}")))
            }
        }
        Some(other) => Err(serde::de::Error::custom(format!("nilai tidak valid: {other}"))),
    }
}

fn deserialize_opt_i64<'de, D>(deserializer: D) -> Result<Option<i64>, D::Error>
where
    D: Deserializer<'de>,
{
    let val = Option::<serde_json::Value>::deserialize(deserializer)?;
    match val {
        None | Some(serde_json::Value::Null) => Ok(None),
        Some(serde_json::Value::Number(n)) => n
            .as_i64()
            .map(Some)
            .ok_or_else(|| serde::de::Error::custom("nilai integer i64 tidak valid")),
        Some(serde_json::Value::String(s)) => {
            let trimmed = s.trim();
            if trimmed.is_empty() {
                Ok(None)
            } else {
                trimmed
                    .parse::<i64>()
                    .map(Some)
                    .map_err(|_| serde::de::Error::custom(format!("angka tidak valid: {trimmed}")))
            }
        }
        Some(other) => Err(serde::de::Error::custom(format!("nilai tidak valid: {other}"))),
    }
}
