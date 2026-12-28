# Ma trận Kiểm thử Phân hệ CRM — Khung Gate G0 (`Test Matrix`)

- **Phiên bản:** `0.1 (Gate G0 — Tuần 1)`
- **Phạm vi truy vết:** `CRM-FR-01..07 → CRM-MF-01..07 → CRM-AC-01..07` + Yêu cầu bảo mật, đồng thời, vận hành (`SYS-01..05`) và cô lập mạng (`LOCAL-01..03`).
- **Trạng thái thực thi Tuần 1:** Khóa khung tiêu chí nghiệm thu & kiểm thử khung tuyến/CSDL; kiểm thử nghiệp vụ sâu và 60 ca tích hợp AI sẽ thực thi ở Tuần 2–4 (Gate G1–G3).

---

## 1. Ánh xạ Nghiệm thu 5 Luồng Nghiệp vụ Gốc (`CRM-MF-01..05`)

| Mã FR | Mã MF / RQ-CORE | Tiêu chí chấp nhận (`AC`) | Tình huống kiểm thử bắt buộc (Happy path + Ngoại lệ) | Phụ trách | Trạng thái |
| :--- | :--- | :--- | :--- | :---: | :---: |
| `CRM-FR-01` | `CRM-MF-01`<br>`CRM-RQ-CORE-01` | `CRM-AC-01`: Nhập lại cùng định danh nguồn không tạo lead trùng. | 1. Tạo lead đơn hợp lệ (có `idempotency_key`).<br>2. Gửi lại cùng `idempotency_key` + cùng payload → không tạo trùng; khác payload → `409`.<br>3. Import CSV có dòng lỗi → trả danh sách dòng cần sửa, không tạo dữ liệu rác.<br>4. Email dùng chung → đánh dấu `needs_review`, không tự gộp. | TV2 | G0 (Đã có khung route/FormRequest) |
| `CRM-FR-02` | `CRM-MF-02`<br>`CRM-RQ-CORE-02` | `CRM-AC-02`: Chuyển lead lặp không tạo nhiều khách hàng hay cơ hội ngoài ý muốn. | 1. Đánh giá lead đủ điều kiện và tạo cơ hội mới.<br>2. Khách đã tồn tại → liên kết `customer_id` hiện hữu.<br>3. Thiếu dữ kiện bắt buộc (dù điểm AI cao) → không tự `qualified`.<br>4. Double-click / retry convert → 1 cơ hội duy nhất. | TV2 | G0 (Đã có khung route/FormRequest) |
| `CRM-FR-03` | `CRM-MF-03`<br>`CRM-RQ-CORE-03` | `CRM-AC-03`: Lịch sử cho biết ai chuyển giai đoạn, khi nào và dựa trên căn cứ nào. | 1. Chuyển giai đoạn hợp lệ, lưu `crm_opportunity_stage_logs`.<br>2. Hai người sửa cùng cơ hội (version cũ) → `409 Conflict`, không ghi đè.<br>3. Thắng/Thua thiếu căn cứ → bị chặn `422`.<br>4. Mở lại (`reopen`) → giữ nguyên kết quả cũ & lý do; giá trị pipeline không ghi nhận là doanh thu. | TV3 | G0 (Đã có Model/State Machine/UI) |
| `CRM-FR-04` | `CRM-MF-04`<br>`CRM-RQ-CORE-04` | `CRM-AC-04`: Không đánh dấu hoàn thành chỉ vì đã đến lịch nhắc. | 1. Lập lịch gọi/họp gắn khách/cơ hội.<br>2. Quá giờ nhắc chưa ghi `outcome` → vẫn giữ `scheduled`, không tự `completed`.<br>3. Lịch xung đột giờ của `assignee_id` → cảnh báo.<br>4. Chuyển giao khi nghỉ → lưu `delegated_from_id` & `delegation_reason`.<br>5. Cron chạy lại cùng `reminder_key` → không tạo task lặp. | TV3 | G0 (Đã có Model/State Machine/UI) |
| `CRM-FR-05` | `CRM-MF-05`<br>`CRM-RQ-CORE-05` | `CRM-AC-05`: Gửi lại bàn giao không tạo báo giá hoặc khách hàng trùng. | 1. Tạo preview merge → chọn bản gốc có duyệt → giữ toàn bộ tham chiếu activity/quote.<br>2. Hồ sơ có giao dịch xung đột hoặc chỉ trùng tên công ty → chặn gộp tự động.<br>3. Bàn giao sang Sales khi Sales tắt/lỗi → giữ `status = pending`.<br>4. Gửi lại bàn giao cùng `idempotency_key` → không tạo báo giá trùng. | TV1 | G0 (Đã có ERD 9 bảng & API contract) |

---

## 2. Ánh xạ Kiểm thử Bảo mật, Phân quyền & Khả chuyển

| Nhóm kiểm thử | Kịch bản kiểm tra bắt buộc | Kết quả mong đợi | Trạng thái |
| :--- | :--- | :--- | :---: |
| Chưa đăng nhập (Guest) | Truy cập `/modules/crm/leads`, `/opportunities`, `/activities` | Chuyển hướng `/login` (`HTTP 302`) | ✅ Đã pass (Tuần 1) |
| Thiếu quyền `access CRM` | Tài khoản không có quyền gọi trực tiếp URL CRM | Từ chối `HTTP 403 Forbidden` | ✅ Đã pass (Tuần 1) |
| Chống IDOR / Quyền đội | User Team A mở ID hồ sơ / ghi chú `is_private` của Team B | Từ chối `403` / `404` ở tầng server | Kế hoạch Tuần 2–4 |
| Tắt phân hệ runtime | Tắt `CRM` trong `system_modules` rồi mở mọi route CRM | Bị chặn `HTTP 404` | Kế hoạch Tuần 2–4 |
| Khả chuyển đa CSDL | Chạy `migrate` & `migrate:rollback` (không dùng `ENUM`) | Pass MySQL (và kiểm tra tương thích PostgreSQL / SQL Server) | ✅ Pass MySQL (Tuần 1) |

---

## 3. Kế hoạch 60 Ca Kiểm thử Tích hợp AI (`SYS-05` — Gate G3)

### 3.1. `CRM-AI-01` (`CRM-FR-06` / `CRM-MF-06` / `CRM-AC-06` — Tối thiểu 30 ca, TV4 + TV2)
- **Happy path & Calibration (6 ca):** snapshot đầy đủ, trả `P(won)`, `confidence`, `top_factors`, `cutoff_at`.
- **Ca khó bắt buộc & kết hợp ≥ 2 ca khó (8 ca):** cold-start không lịch sử, đổi nguồn chiến dịch, lớp `won` hiếm, cùng khách có nhiều cơ hội (kết hợp ít nhất 2 điều kiện đồng thời).
- **Thiếu dữ liệu & Abstain (4 ca):** thiếu trường chính → trả `abstained` + `missing_fields_warning`, không tự đóng `lost`.
- **Quyền, Stale Snapshot & Đồng thời (6 ca):** không có quyền, thu hồi `access CRM` giữa lúc queued, sửa Lead sau khi chấm (`expired`), 2 người cùng bấm Accept (`409`), retry trùng `idempotency_key`.
- **Lỗi vận hành & Người dùng từ chối (6 ca):** AI service down / timeout / OOM → `failed` nhưng nghiệp vụ CRM gốc vẫn chạy bình thường; người dùng sửa/từ chối lưu lý do.

### 3.2. `CRM-AI-02` (`CRM-FR-07` / `CRM-MF-07` / `CRM-AC-07` — Tối thiểu 30 ca, TV5 + TV1)
- **Happy path Ranking & Preview Merge (6 ca):** trả Top-k nghi trùng, `matched_fields`, `differences`, chỉ xem trước không tự xóa.
- **Ca khó bắt buộc & kết hợp ≥ 2 ca khó (10 ca):** tên tiếng Việt có/không dấu, email dùng chung, đổi SĐT, hai người cùng tên, công ty con (và kết hợp ≥ 2 điều kiện như *tên không dấu + đổi SĐT*, *trùng tên + cùng công ty*).
- **No-match & Abstain (4 ca):** không có bản trùng hoặc bằng chứng mơ hồ → `abstained` / `matches = []`.
- **Quyền phạm vi đọc, Stale & Đồng thời (6 ca):** không trả hồ sơ ngoài phạm vi quyền đọc, đổi hồ sơ → `expired`, 2 người duyệt merge đồng thời (`409`), retry trùng key.
- **Lỗi vận hành & Từ chối (4 ca):** AI service down / timeout → vẫn thao tác tra cứu/merge thủ công bình thường; từ chối đề nghị có lưu lý do.

| Test ID | Nhóm kiểm thử | Nội dung kiểm thử | Kết quả mong đợi |
|---|---|---|---|
| AI02-01 | Happy path | Tìm kiếm khách hàng trùng email | Trả về Top-k phù hợp |
| AI02-02 | Happy path | Tìm kiếm khách hàng trùng số điện thoại | Hiển thị kết quả nghi trùng |
| AI02-03 | Happy path | Kiểm tra matched_fields | Hiển thị trường khớp |
| AI02-04 | Happy path | Kiểm tra differences | Hiển thị thông tin khác nhau |
| AI02-05 | Happy path | Xem trước hợp nhất | Chỉ preview, không tự xóa |
| AI02-06 | Happy path | Người dùng chỉ thực hiện hợp nhất sau khi người dùng xác nhận; kiểm tra quyền và phiên bản hồ sơ trước khi thực hiện; không tự động xóa dữ liệu. | Thực hiện theo quyền và xác nhận |
| AI02-07 | Ca khó | Hai bản ghi có tên tiếng Việt giống nhau nhưng một bản có dấu, một bản không dấu | Xếp hạng đúng bản ghi nghi trùng khi có đủ thông tin đối chiếu; hiển thị trường khớp |
| AI02-08 | Ca khó | Hai người dùng chung email nhưng họ tên và số điện thoại khác nhau | Không tự kết luận là cùng một người chỉ dựa vào email |
| AI02-09 | Ca khó | Khách hàng đổi số điện thoại nhưng email và thông tin khác phù hợp | Xếp hạng bản ghi nghi trùng, hiển thị SĐT khác nhau |
| AI02-10 | Ca khó | Hai khách hàng trùng họ tên nhưng email và SĐT khác nhau | Phân biệt hai người, không tự động gộp |
| AI02-11 | Ca khó | Hai công ty thuộc cùng tập đoàn nhưng là hai công ty con khác nhau | Không kết luận trùng chỉ vì có quan hệ công ty mẹ - công ty con |
| AI02-12 | Ca khó kết hợp | Tên không dấu kết hợp với số điện thoại đã thay đổi | Đối chiếu thêm email và địa chỉ; hiển thị khác biệt chính xác |
| AI02-13 | Ca khó kết hợp | Trùng tên và cùng công ty nhưng email, SĐT khác nhau | Không mặc định hai bản ghi là cùng khách hàng |
| AI02-14 | Ca khó kết hợp | Dùng chung email kết hợp với tên khác nhau và SĐT khác nhau | Không tự động xác định trùng; thể hiện bằng chứng mâu thuẫn |
| AI02-15 | Ca khó kết hợp | Tên không dấu, đổi SĐT và có cùng công ty | Đối chiếu các trường còn lại; không tự động hợp nhất khi chưa đủ bằng chứng |
| AI02-16 | Ca khó kết hợp | Trùng tên, cùng công ty nhưng địa chỉ và SĐT khác nhau | Phân biệt trường hợp trùng thông tin bề ngoài với khách hàng thực sự trùng |
| AI02-17 | No-match | Tìm kiếm khách hàng nhưng không có bản ghi nào phù hợp | Trả về `matches = []`, không đề xuất bản ghi trùng |
| AI02-18 | Abstain | Có nhiều bản ghi tương tự nhưng bằng chứng không đủ để xác định trùng | Trả về `abstained`, không tự động kết luận trùng |
| AI02-19 | No-match | Tìm kiếm khách hàng mới chưa từng xuất hiện trong hệ thống | Trả về `matches = []`, không tạo kết quả trùng giả |
| AI02-20 | Abstain | Thông tin đầu vào thiếu hoặc không đủ chất lượng để so sánh | Trả về `abstained` và ghi nhận lý do không đủ bằng chứng |
| AI02-21 | Quyền đọc | Người dùng tìm kiếm nhưng có bản ghi nằm ngoài phạm vi quyền đọc | Không trả về thông tin hoặc dữ liệu của bản ghi không được phép đọc |
| AI02-22 | Quyền đọc | Quyền đọc của người dùng bị thu hồi trong quá trình xử lý yêu cầu | Hệ thống kiểm tra lại quyền và từ chối trả dữ liệu không còn được phép truy cập |
| AI02-23 | Stale | Hồ sơ nguồn bị thay đổi sau khi tạo kết quả preview | Trả về trạng thái `expired`, yêu cầu tạo preview mới |
| AI02-24 | Đồng thời | Hai người dùng cùng xác nhận hợp nhất một cặp hồ sơ | Chỉ một yêu cầu thành công; yêu cầu còn lại nhận lỗi `409 Conflict` |
| AI02-25 | Retry | Gửi lại yêu cầu hợp nhất với cùng idempotency key và cùng dữ liệu | Không thực hiện hợp nhất hai lần; trả về kết quả nhất quán |
| AI02-26 | Retry | Sử dụng lại idempotency key cho một yêu cầu có dữ liệu khác | Từ chối yêu cầu và thông báo xung đột key |
| AI02-27 | Lỗi vận hành | AI service bị ngừng hoạt động khi người dùng tìm kiếm khách hàng | Thông báo AI tạm thời không khả dụng; người dùng vẫn tra cứu thủ công bình thường |
| AI02-28 | Lỗi vận hành | AI service phản hồi quá thời gian chờ (timeout) | Ghi nhận trạng thái lỗi, mã theo dõi và cơ chế retry an toàn; không làm gián đoạn quy trình thủ công |
| AI02-29 | Từ chối | Người dùng từ chối đề nghị hợp nhất và nhập lý do | Lưu lý do từ chối, người dùng không bị buộc phải hợp nhất |
| AI02-30 | Từ chối | Người dùng từ chối đề nghị hợp nhất nhưng không nhập lý do | Yêu cầu nhập lý do trước khi ghi nhận việc từ chối |

---

## 4. Kiểm thử Cô lập Mạng & Vận hành Thực (`SYS-04` & `LOCAL-03` — Gate G4)
- [ ] Chạy đủ 7 flows khi mạng Docker chặn Internet (`deny-egress`).
- [ ] Thử trỏ URL model sang endpoint ngoài / IP ngoài / redirect ngoài → bị chặn 100% trước khi gửi dữ liệu.
- [ ] Đo hiệu năng 1 & 5 job đồng thời (`p50`/`p95` queue wait & inference, RAM/CPU) và diễn tập rollback checkpoint.
- [ ] Kiểm tra log/metrics không chứa PII hay secret.
