# Sơ đồ kiến trúc và phân công nhóm

## 1. Kiến trúc và stack đã thống nhất

- **Backend Web:** PHP Laravel, render giao diện bằng Blade; Alpine.js/fetch JSON cho tương tác nhẹ.
- **Dịch vụ AI:** Python FastAPI chạy local, `POST /v1/moderate`; kết hợp mô hình phân loại spam với rule phát hiện nội dung lặp/link và ngưỡng `spam_threshold` theo từng phòng livestream.
- **Cơ sở dữ liệu:** Cloud PostgreSQL miễn phí (Neon hoặc Supabase), kết nối qua SSL.
- **Cập nhật bình luận:** JSON polling theo cursor `after_id` mỗi 3–5 giây. Bình luận `pending_review` chỉ hiển thị cho người gửi.
- **API tích hợp ngoài:** `POST /api/v1/external/comments`, xác thực qua header `X-API-Key` và `Idempotency-Key`.

### Sơ đồ thành phần

```mermaid
flowchart LR
    Viewer["Người xem / Streamer / Moderator / Admin"]
    External["Nền tảng ngoài"]
    Web["Laravel Web<br/>Blade + fetch JSON<br/>Auth / RBAC / Moderation"]
    AI["FastAPI local<br/>POST /v1/moderate"]
    DB[("Cloud PostgreSQL<br/>SSL")]

    Viewer <-->|"Trang phòng, bình luận,<br/>polling after_id (3–5 giây)"| Web
    External -->|"POST /api/v1/external/comments<br/>X-API-Key + Idempotency-Key"| Web
    Web -->|"comment + threshold<br/>timeout ngắn"| AI
    AI -->|"status + spam_score + reason"| Web
    Web <-->|"users, streams, comments,<br/>moderation_logs, api_clients"| DB
```

Laravel là điểm tiếp nhận cho giao diện và API ngoài, đồng thời lưu trạng thái bình luận vào PostgreSQL. Khi dịch vụ AI không sẵn sàng hoặc phản hồi không hợp lệ, bình luận phải được giữ ở `pending_review`; không đưa nội dung chưa có quyết định vào feed công khai.

## 2. Phân công 4 thành viên

Các luồng được tách theo thư mục và hợp đồng chung để có thể làm song song. Thành viên giữ phạm vi phụ trách, cập nhật hợp đồng khi có thay đổi và phối hợp review trước khi ghép.

| Thành viên | Trọng tâm trong 3 ngày | Thư mục / file chính | Đầu ra cần bàn giao |
|---|---|---|---|
| **Nguyễn Việt Hoàng** — Core Platform, Auth, RBAC & Stream | Cloud PostgreSQL (SSL); migrations/seeders cho 4 vai trò (`viewer`, `streamer`, `moderator`, `admin`); phòng livestream và video mẫu; gửi bình luận an toàn/idempotent; polling `after_id`; chốt `docs/CONTRACT.md`. | `apps/web-php` (Auth, Stream, Migrations/Seeders), `infra/db/`, `docs/CONTRACT.md` | Bản gốc chạy được trên DB thật và hợp đồng JSON/API ổn định để 3 thành viên còn lại tích hợp. |
| **Cao Minh Hưng** — Dịch vụ AI phân loại spam | FastAPI `POST /v1/moderate`; mô hình local và rule phát hiện lặp/link; áp dụng `spam_threshold` theo phòng; endpoint `/health`; chế độ giả lập lỗi/timeout. | `apps/ai-service/` | Service chạy độc lập, script đánh giá ngưỡng và báo cáo tỷ lệ spam bỏ lọt (FN) / giữ nhầm (FP). |
| **Nguyễn Trung Kiên** — Kiểm duyệt, lịch sử, thống kê & API ngoài | Client PHP gọi Python với timeout ngắn, fallback `pending_review`, retry không trùng; hàng chờ lọc theo phòng/thời gian/trạng thái và cập nhật từng dòng giữ bộ lọc; `moderation_logs` gồm cả khôi phục; thống kê admin; API `X-API-Key`; module tích hợp tham chiếu. | `apps/web-php` (Moderation, Audit, Stats, External API), `apps/external-client/` | Luồng duyệt/ẩn/khôi phục có nhật ký đầy đủ và module tham chiếu gửi bình luận, nhận trạng thái. |
| **Mạc Đức Thắng** — UI/UX, Dataset, Test & Bàn giao | Giao diện responsive và điều hướng bàn phím; thông báo chữ cho trạng thái đang xử lý/lỗi/rỗng; thanh chỉnh ngưỡng cho streamer; tập dữ liệu tiếng Việt (UCI SMS, link hợp lệ, quảng cáo lặp); test tự động PHP–Python; PR/Release; README. | `datasets/`, `tests/`, `docs/README.md`, GitHub Release | Dataset sạch có thể chia sẻ hợp pháp; minh chứng một bug và commit sửa lỗi; bản Release cài chạy được; README nêu cấu hình, nguồn và giấy phép. |

## 3. Luồng làm việc trong 3 ngày

### Ngày 1 — Chốt hợp đồng và dựng lõi độc lập

- Buổi sáng (30–60 phút đồng bộ): Người 1 chốt `docs/CONTRACT.md`, gồm schema `comments`/`streams`/`moderation_logs`, payload `POST /v1/moderate`, header `X-API-Key` và `Idempotency-Key`; sau đó đẩy khung repository lên Git.
- Tách nhánh theo phạm vi của từng thành viên để bắt đầu làm song song.
- Thay đổi payload, schema hoặc enum phải được cập nhật trong hợp đồng chung trước khi tích hợp.

### Ngày 2 — Ghép nối thật, xử lý lỗi và tối ưu ngưỡng

- Ghép PHP – Python – Cloud DB. Người 3 thay `MockModerationClient` bằng client gọi FastAPI thật, đặt timeout ngắn, fallback về `pending_review` và giữ `idempotency_key` khi retry.
- Kiểm tra các luồng đặc thù giữa moderation, trạng thái bình luận, hàng chờ và polling.
- Mỗi thành viên mở PR và tham gia review chéo; ghi nhận ít nhất một lỗi thật cùng commit sửa lỗi để làm minh chứng kiểm thử/sửa lỗi và đóng góp cá nhân.

### Ngày 3 — UAT, Release và nghiệm thu/bảo vệ

- Chạy kiểm thử end-to-end qua giao diện Laravel, dịch vụ FastAPI và Cloud PostgreSQL.
- Người 4 chốt README (cấu hình, phiên bản, nguồn/giấy phép mã–mô hình–dữ liệu và một ca xử lý sai), sau đó tạo Git tag/Release.
- Mỗi thành viên trình bày và vận hành trực tiếp đúng phần mã mình phụ trách; chuẩn bị giải thích cách xử lý một yêu cầu sửa đổi nhỏ.

## 4. Điểm kiểm tra chéo trước khi khóa code

- **Bảo mật và hiển thị:** Không để lộ API key thô trong repository hoặc frontend; mọi bình luận phải được escape khi render để chống XSS.
- **Nhất quán trạng thái:** Bình luận `pending_review` chỉ hiện cho người gửi tại phòng livestream, không xuất hiện trong feed chung.
- **Ổn định Cloud DB miễn phí:** Kiểm tra giới hạn kết nối và thời gian sleep trước giờ nghiệm thu/triển khai để tránh lỗi khi chạy chuỗi test liên tiếp.

## 5. Hợp đồng tích hợp và nguyên tắc bàn giao

- Laravel và FastAPI dùng chung request/response đã chốt trong `docs/CONTRACT.md`; không tự ý đổi tên trường hoặc enum khi chưa cập nhật hợp đồng.
- Mỗi bình luận gửi lại khi retry phải dùng lại `Idempotency-Key`; API ngoài không được lưu hoặc ghi log API key thô.
- Giao diện công khai chỉ hiển thị `published`. `pending_review` được giữ riêng cho người gửi; `hidden` không xuất hiện trên feed.
- Mỗi PR cần nêu phạm vi, cách kiểm thử và các quyết định ảnh hưởng đến thành viên khác. Thay đổi liên quan nhiều luồng cần review chéo trước khi merge.
