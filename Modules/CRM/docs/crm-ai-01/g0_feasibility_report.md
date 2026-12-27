\# G0 Feasibility Report — CRM-AI-01



\- \*\*Ngày lập:\*\* 27/12/2026 (bù PR G0)

\- \*\*Kết luận G0:\*\* \*\*ĐẠT CÓ ĐIỀU KIỆN\*\* (chuyển tiếp sang G1 sau khi chốt 3 điểm schema với TV1/TV2).



\## 1. Mức độ sẵn sàng của repo

\- Đã có migration `2026\_12\_22\_010000\_create\_crm\_core\_tables.php` gồm `crm\_leads`, `crm\_customers`, `crm\_opportunities`, `crm\_activities`, `crm\_ai\_predictions`.

\- Đã có `StoreLeadRequest.php` và `ai\_contract.json` (xác nhận `third\_party\_api\_allowed: false`, yêu cầu `dataset\_manifest`, `split\_hashes`, `train\_code`, `checkpoint\_sha256`, `evaluation\_report`, `baseline\_and\_ablation`).



\## 2. Rủi ro chính \& hướng giảm thiểu

\- \*\*Nguồn dữ liệu `DATA-04`:\*\* chưa chốt file dữ liệu thực đủ `>= 2.000` thực thể độc lập và `>= 100` positive -> khóa nguồn dữ liệu hợp pháp ngay đầu Tuần 2 (G1).

\- \*\*Leakage nhãn \& cửa sổ `horizon`:\*\* chưa chốt quy tắc `won/lost` -> bắt buộc kiểm chứng bằng `leakage\_audit` ở G1.

\- \*\*Encoding \& môi trường Docker:\*\* `docker-compose.yml` yêu cầu `--profile mysql` để có `db\_mysql`; `StoreLeadRequest.php` / `ai\_contract.json` có ký tự lỗi mã hóa -> cần đối chiếu bản gốc trước khi viết test tích hợp.

\- \*\*Hiệu năng vận hành (`SYS-04` / `LOCAL-03`):\*\* kiểm tra RAM/CPU và chạy offline ở G3–G4.

```\[cite: 1, 4, 10, 11, 12, 13, 14, 15, 16, 17]

