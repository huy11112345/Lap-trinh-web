\# Schema Mapping — CRM-AI-01 (Gate G0)



Nguồn đối chiếu:

\- DB Migration: `Modules/CRM/Database/Migrations/2026\_12\_22\_010000\_create\_crm\_core\_tables.php`

\- Form Request: `Modules/CRM/Http/Requests/StoreLeadRequest.php`

\- Contract: `Modules/CRM/Examples/ai\_contract.json`



| Feature / Tín hiệu dự kiến | Cột ERD (`crm\_\*`) | Field Form (`StoreLeadRequest`) | Có tại `<= cutoff\_at`? | PII? | Trạng thái | Ghi chú / Fallback |

| :--- | :--- | :--- | :--- | :--- | :--- | :--- |

| `lead\_source` | `crm\_leads.source` | `source` | Có | Không | `OK` | Dùng cho baseline \& slice đổi nguồn chiến dịch |

| `source\_external\_id` | `crm\_leads.source\_external\_id` | `source\_external\_id` | Có | Không | `OK` | Dùng group/dedup, không đưa trực tiếp làm feature thô |

| `company\_name` | `crm\_leads.company\_name` | `company\_name` | Có | Thấp | `OK` | Nullable; đối chiếu `crm\_customers.company\_name` |

| `industry` | `crm\_leads.industry` | `industry` | Có | Không | `OK` | Nullable; fallback `missing\_at\_cutoff` |

| `need\_type` | `crm\_leads.need\_type` | `need\_type` | Có | Không | `OK` | Nullable; phân loại nhu cầu |

| `need\_summary` | `crm\_leads.need\_summary` | `need\_summary` | Có | Có (nếu gõ SĐT/email) | `OK` | Mask PII trước khi lưu log/train; lọc `<= cutoff\_at` |

| `completeness\_score` | `crm\_leads.completeness\_score` | \*(không nhập trực tiếp)\* | Có | Không | `OK` | Tính lại snapshot tại `cutoff\_at` |

| `consent\_status` | `crm\_leads.consent\_status` | `consent\_status` | Có | Không | `OK` | Kiểm tra đồng bộ `consent\_updated\_at` |

| `team\_code` | `crm\_leads.team\_code` | `team\_code` | Có | Không | `OK` | Phục vụ group/slice theo team |

| `owner\_id` | `crm\_leads.owner\_id` | `owner\_id` | Có | Không | `OK` | Nullable; có thể đổi theo thời gian |

| `first\_contact\_due\_at` | `crm\_leads.first\_contact\_due\_at` | `first\_contact\_due\_at` | Có | Không | `OK` | Tính delta thời gian so với `cutoff\_at` |

| `email`, `phone`, `address`, `name` | `crm\_leads.\*` / `crm\_customers.\*` | `email`, `phone`, `address`, `name` | Có | Có (PII) | `DROP\_LEAKAGE` | Loại khỏi feature AI; không commit PII |

| `status`, `converted\_at`, `converted\_customer\_id` | `crm\_leads.\*` | \*(không có)\* | Dễ rò rỉ | Không | `DROP\_LEAKAGE` | Chỉ dùng gán nhãn khi đủ `horizon` |

| `opportunity.stage`, `probability`, `closed\_at` | `crm\_opportunities.\*` | \*(không có)\* | Dễ rò rỉ | Không | `DROP\_LEAKAGE` | Trạng thái tương lai/sau chuyển đổi -> cấm làm feature |

| `activity\_count\_cutoff`, `last\_activity\_delta` | `crm\_activities` | \*(không có)\* | Cần xác nhận mốc | Không | `NEED\_MIGRATION` | Cần chốt cột/index lọc sự kiện `<= cutoff\_at` |

| `cutoff\_at`, `input\_snapshot`, `input\_hash`, `confidence`, `abstain\_reason` | `crm\_ai\_predictions.\*` | \*(không có)\* | Snapshot suy luận | Không | `OK` | Đã có bảng lưu vết, `checkpoint\_sha256`, `expired\_reason` |



\## Điểm cần TV1 \& TV2 chốt

1\. Quy tắc ánh xạ nhãn `won/lost` từ `crm\_leads.status` / `crm\_opportunities.stage` và độ dài `horizon`.

2\. Mốc thời gian chuẩn trên `crm\_activities` để lọc `<= cutoff\_at`.

3\. Bản UTF-8 sạch cho `StoreLeadRequest.php` và `ai\_contract.json` (đang thấy lỗi mojibake khi đọc).

