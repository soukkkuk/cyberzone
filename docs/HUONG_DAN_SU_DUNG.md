# HƯỚNG DẪN SỬ DỤNG WEBSITE CYBERZONE

**CyberZone – Cyber Gaming Center Management System**
Nhóm 7 · Trường Đại học Nguyễn Tất Thành · Viện Đào tạo Song ngữ NTT · GVHD: Ma Ngân Giang

Tài liệu này đi theo đúng thứ tự nên trình bày: **chuẩn bị máy → giới thiệu tổng quan → demo theo từng vai trò → quy tắc nghiệp vụ → xử lý sự cố**.
Giao diện website bằng tiếng Anh; tên menu/nút được ghi **in đậm** đúng như trên màn hình.

---

## PHẦN 0. CHUẨN BỊ TRƯỚC KHI DEMO (làm trước buổi trình bày 10–15 phút)

### Bước 1 – Bật MySQL
Bật MySQL 8.0 như bình thường (XAMPP Control Panel hoặc dịch vụ MySQL). Database tên **`cyberzone`**, cổng **3306**.

### Bước 2 – Chạy website
Mở PowerShell:

```powershell
cd C:\xampp\htdocs\cyberzone
C:\xampp\php\php.exe artisan serve
```

Thấy dòng `Server running on [http://127.0.0.1:8000]` là được. **Giữ nguyên cửa sổ này** trong suốt buổi demo (đóng là website tắt).

### Bước 3 – Mở trình duyệt
- Website khách: **http://127.0.0.1:8000**
- Trang quản lý: **http://127.0.0.1:8000/admin** (đăng nhập bằng tài khoản nhân sự)

Gợi ý: mở **2 trình duyệt khác nhau** (ví dụ Chrome và Edge) hoặc 1 cửa sổ thường + 1 cửa sổ ẩn danh: một bên đăng nhập **khách**, một bên đăng nhập **nhân viên/quản lý**, để thấy hai bên trao đổi dữ liệu với nhau ngay.

> Website **không cần Internet**: Bootstrap và biểu tượng đã được tải về máy (thư mục `public/vendor`).

### Bước 4 – Dọn trạng thái trước khi demo (quan trọng)
- Đăng nhập **manager**, vào **Sessions**. Nếu còn phiên đang chạy từ hôm trước (hiện có **PC02 – Customer One, mở từ 07/12**), bấm **End session** → vào hóa đơn → thu tiền **Cash**, hoặc nếu đó chỉ là thử nghiệm thì dùng **Cancel this invoice** (ghi lý do "Test session"). Nếu không, khách đó sẽ bị chặn vì "unpaid invoice".
- (Tùy chọn) Kiểm tra database còn đúng bằng selftest – xem `tests/CyberZone/README.md`, kết quả mong đợi `74 passed, 0 failed`.

### Bước 5 – Tài khoản demo

Mật khẩu **tất cả**: `Cyber@123` · PIN ví của các khách mẫu: `123456`

| Vai trò | Email đăng nhập | Ghi chú |
|---|---|---|
| Admin | admin@cyberzone.test | Chỉ quản trị hệ thống |
| Manager | manager@cyberzone.test | Nguyen Van An – quản lý kinh doanh |
| Staff | staff1@cyberzone.test … staff5@cyberzone.test | Nhân viên quầy (staff3 làm ca đêm) |
| Customer | customer1@cyberzone.test … customer6@cyberzone.test | Thành viên |

Khách mẫu (số liệu hiện tại):

| Mã | Hạng | Giảm giờ chơi | Ví |
|---|---|---|---|
| CUS0001 Customer One | Bronze | 0% | 200.000 |
| CUS0002 Customer Two | Bronze | 0% | 50.000 |
| CUS0003 Customer Three | Bronze | 0% | 0 |
| CUS0004 Customer Four | **Gold** | **5%** | 2.050.000 |
| CUS0005 Customer Five | Bronze | 0% | 20.000 |
| CUS0006 Customer Six | **Silver** | **3%** | 500.000 |

### Bước 6 – Nên biết trước về thời gian
- **Combo sáng** chỉ mở được từ **06:00 đến 15:00**, **combo tối** từ **18:00 đến 03:00** (vì combo phải chơi trọn 3 tiếng trong khung). **Từ 15:00 đến 18:00 chỉ có tính theo giờ** – nếu demo buổi chiều thì combo sẽ bị mờ, đó là đúng quy tắc.
- **Mã check-in** đổi mỗi ngày, xem ở **Dashboard** của nhân viên.
- **Yêu cầu máy** giữ máy **10 phút**, quá hạn tự hủy.

---

## PHẦN 1. GIỚI THIỆU TỔNG QUAN (nói đầu tiên, khoảng 2 phút)

**Câu mở đầu gợi ý:** "CyberZone là một ERP mini cho phòng game 25 máy (20 máy A&R, 5 máy STREAM), 5 nhân viên, 1 quản lý, mở cửa 24/7. Hệ thống gồm các phân hệ **vận hành phòng game, CRM (khách hàng), SCM (kho), HRM (nhân sự – lương)**, cộng thêm **Sales/Marketing** và các khái niệm sản xuất **ATO, MRP, MPS, S&OP**."

**Kiến trúc:** 1 project Laravel, **2 giao diện** dùng chung **1 Backend** và **1 database MySQL**:

| Giao diện | Địa chỉ | Người dùng | Phong cách |
|---|---|---|---|
| Customer Website | `/` | Khách thành viên | Gaming, tối, nhấn xanh lá |
| Management Dashboard | `/admin` | Admin, Manager, Staff | Chuyên nghiệp, tối, menu bên trái |

**4 vai trò và phân quyền (RBAC):** 56 quyền, kiểm tra **ở Backend** (gõ thẳng địa chỉ trang không có quyền → bị chặn 403, không chỉ là ẩn nút).

| Vai trò | Số quyền | Làm gì |
|---|---|---|
| Admin | 7 | Tài khoản, xem ma trận quyền, cấu hình, nhật ký – **không** làm nghiệp vụ |
| Manager | 43 | Toàn bộ kinh doanh và báo cáo |
| Staff | 15 (+ tối đa 12 quyền Manager cấp thêm) | Quầy: phiên chơi, đơn, thu tiền |
| Customer | 6 | Tự phục vụ trên website |

**Đăng nhập chung một trang** `/login`: hệ thống tự đưa khách về `/`, nhân sự về `/admin`.

---

## PHẦN 2. DEMO KHÁCH HÀNG (Customer Website)

### 2.1 Trang công khai (chưa đăng nhập)
| Menu | Xem gì | Nói gì |
|---|---|---|
| **Home** | Số máy trống/tổng, 2 khu máy và giá giờ | Số liệu lấy trực tiếp từ database |
| **Pricing** | Giá giờ, giá mỗi 15 phút, combo 3 tiếng, hạng thành viên | A&R 20.000đ/giờ (5.000đ/15 phút), STREAM 27.000đ/giờ (6.750đ/15 phút); combo A&R 40K sáng/50K tối, STREAM 60K/69K; Bronze/Silver/Gold giảm 0/3/5% tiền giờ |
| **Machines** | 25 ô máy, màu theo trạng thái | Trang **tự cập nhật mỗi 10 giây** bằng JavaScript; 4 trạng thái: Available, Reserved, In Use, Maintenance |

### 2.2 Đăng ký / đăng nhập
1. **Register**: họ tên, số điện thoại (10 số, bắt đầu bằng 0), email, mật khẩu ≥ 8 ký tự → tài khoản hạng **Bronze**, ví **0đ**, mã tự sinh **CUS0007…** (ví do **trigger** trong database tự tạo).
2. **Log in** bằng `customer1@cyberzone.test` / `Cyber@123`.
3. Menu tài khoản (bấm tên khách góc phải): **Wallet**, **History & invoices**, **Profile & PIN**, **Log out**.

### 2.3 Ví và nạp tiền mô phỏng – menu **Wallet**
1. Xem số dư, hạng, **thanh tiến độ lên hạng**, **điểm tích lũy**, lịch sử giao dịch và lịch sử điểm.
2. **Top up** → chọn 50K/100K/200K hoặc nhập (10.000–5.000.000, bội số 1.000) → **Continue to payment**.
3. Sang trang **DemoPay** (nền sáng, dải vàng "DEMO – no real money") → **Pay** → ví cộng tiền ngay; hoặc **Cancel** → không cộng gì.
4. Demo lên hạng: customer1 đang Bronze, tổng nạp 200.000 → nạp **300.000** → thông báo **"you are now a Silver member"**.

**Nói gì:** "Số dư ví **không bao giờ sửa trực tiếp**: mỗi lần nạp/trả là một dòng trong sổ cái `wallet_transactions`, trigger tự cập nhật số dư và chặn số dư âm. Bấm Pay hai lần cũng chỉ cộng một lần."

### 2.4 Gửi yêu cầu dùng máy – menu **Machines** → nút **Request**
1. (Bên nhân viên) mở **Dashboard** để lấy **mã check-in 6 số** của hôm nay.
2. (Bên khách) **Machines** → máy trống bấm **Request** → chọn gói (theo giờ / combo nếu đang trong khung giờ) → nhập **mã check-in** → **Send request**.
3. Máy chuyển **Reserved**, khách thấy chữ **"Your request"**; trang **My request** đếm ngược **10 phút**, có nút **Cancel request**.
4. Hết 10 phút chưa ai duyệt → **Expired**, máy về Available.

**Nói gì:** "Mã check-in chứng minh khách **đang có mặt ở quán**; mã tính bằng HMAC từ ngày + khóa bí mật nên mỗi ngày tự đổi. Khách còn **hóa đơn chưa trả** hoặc **đang chơi máy khác** thì không gửi yêu cầu được."

### 2.5 Đặt trước máy – menu **Book ahead**
1. Chọn máy, giờ bắt đầu (bước 15 phút), số giờ (1–5) → **Book**.
2. Quy tắc: trước **tối đa 3 ngày**, sớm nhất **1 giờ** trước giờ chơi, mỗi khách **1 lượt** chưa dùng, không trùng giờ người khác. Hủy được trước giờ chơi.
3. Từ **30 phút trước** giờ đặt, máy được **giữ** (người khác không mở được); **trễ 15 phút** → **NoShow** (hiển thị "Missed"); **2 lần NoShow / 30 ngày** → bị chặn đặt **7 ngày**. Không cọc.

### 2.6 Đặt đồ ăn – menu **Food & drinks**
- **Chỉ đặt được khi đang có phiên chơi** (giao tới máy đang ngồi). Chưa chơi → trang báo "You are not playing right now".
- Chọn số lượng → tổng tiền hiện ngay → ghi chú → **Place order**. Có **Gamer Combo 35.000** (mì + Dasani + snack).
- Theo dõi: **Waiting → Preparing → Delivered**; khi còn Waiting khách tự **Cancel** được.
- Tiền đồ ăn **cộng vào hóa đơn của phiên**, trả khi chơi xong.

### 2.7 Lịch sử, trả hóa đơn, mã khuyến mãi – **History & invoices**
1. Hóa đơn **Unpaid** hiện nổi trên đầu với nút **Pay now**.
2. Mở hóa đơn → (tùy chọn) nhập **Promotion code** → **Apply**.
3. Nhập **PIN ví** → **Pay … VND** → hóa đơn **Paid**, được cộng **điểm** (1 điểm / 10.000đ).
4. Sai PIN báo số lần còn lại; **sai 5 lần khóa PIN 15 phút**.

### 2.8 Hồ sơ – **Profile & PIN**
Sửa họ tên, số điện thoại; **đổi mật khẩu** (phải nhập mật khẩu cũ); **đặt/đổi PIN ví** (phải nhập mật khẩu đăng nhập; PIN dễ đoán như 111111, 123456 bị từ chối).

---

## PHẦN 3. DEMO NHÂN VIÊN QUẦY (đăng nhập staff1@cyberzone.test)

### 3.1 **Dashboard**
Mã check-in hôm nay, số yêu cầu máy đang chờ, phiên đang chạy, đơn cần làm, hóa đơn chưa trả, hàng dưới mức tối thiểu, số máy theo trạng thái. **Staff không thấy doanh thu** (chỉ Manager thấy).

### 3.2 **Machine requests** – duyệt yêu cầu từ web
- **Approve & start**: mở phiên ngay cho khách đó (máy Reserved → In Use, yêu cầu → Approved).
- **Reject**: bắt buộc ghi lý do; khách thấy lý do ở trang My request; máy về Available.

### 3.3 **Sessions** – sơ đồ phòng máy (trang chính của quầy)
- 25 ô máy: máy đang chơi hiện tên khách, gói, **đồng hồ chạy từng giây**, **tiền tạm tính** (cập nhật mỗi 15 giây); nhãn **"Booked …"** nếu máy có lượt đặt trước.
- **Open** (máy trống): nhập **khách thành viên** (số điện thoại / mã / email) **hoặc tên khách vãng lai** → chọn gói. Chọn **combo** thì phải **trả trước** bằng **Cash** hoặc **Member wallet (PIN)**.
- **End session** → xem **bảng tính tiền** trước → **Confirm end session**. Máy về **Available ngay**, hóa đơn **Unpaid**.
- Nếu còn **đơn đồ ăn chưa giao** → **không cho kết thúc**, báo rõ mã đơn.

**Ví dụ tính tiền để nói:**
| Tình huống | Tiền |
|---|---|
| Khách vãng lai A&R 61 phút | 5 khối × 5.000 = **25.000** |
| Khách Silver STREAM 60 phút | 27.000 − 3% (810) = **26.190** |
| Combo sáng STREAM chơi 3h20 (khách Gold) | 60.000 + 13.500 quá giờ − 5% của phần quá giờ (675) = **72.825** |

### 3.4 **Bookings** – lượt đặt trước
Danh sách sắp tới; khi đến giờ giữ máy hiện nút **Member arrived · start** (mở phiên đúng khách đó, lượt đặt → Used); **Cancel** hộ khách.

### 3.5 **Food orders** – đơn đồ ăn
- Tab **To do**: mỗi đơn ghi số máy, món, ghi chú; món thiếu hàng báo đỏ. Nút **Confirm**, **Delivered**, **Cancel** (bắt buộc lý do).
- **Delivered** mới **trừ kho**; Gamer Combo trừ **từng thành phần** (mì, Dasani, snack).
- **New order / take-away**: tạo đơn cho một máy đang chơi, hoặc **bán mang đi** (trả ngay Cash/Wallet, hóa đơn Paid luôn).

### 3.6 **Invoices** – hóa đơn và thu tiền
- Tab **Unpaid / Open / Paid / Cancelled**, tìm theo mã, tên, số điện thoại, số máy.
- Mở hóa đơn → (tùy chọn) **Apply code** khuyến mãi → **Receive payment**: Cash hoặc Wallet (khách nhập PIN); **trả một phần được** (một phần ví + phần còn lại tiền mặt).
- Bấm thanh toán hai lần chỉ ghi **một** lần (idempotency key).

### 3.7 **Members & wallets** – khách hàng
Tìm khách; **Cash top-up** (nhận tiền mặt nạp ví, tự lên hạng nếu đủ).

### 3.8 **My attendance** – chấm công
**Check in** chỉ khi **có lịch ca hôm đó**, sớm tối đa **30 phút**; **Check out** → số giờ làm (tính từ giờ bắt đầu ca). Muốn demo: Manager phải **xếp ca hôm nay** trước (mục 4.5).

---

## PHẦN 4. DEMO QUẢN LÝ (đăng nhập manager@cyberzone.test)

Manager làm được **tất cả** việc của Staff, cộng thêm:

### 4.1 **Dashboard**
Thêm **doanh thu hôm nay / hôm qua / tháng này** và **biểu đồ 7 ngày**.

### 4.2 Phòng máy – **Computers**, **Maintenance**, **Pricing**
- **Computers**: thêm máy (ví dụ PC26 → hiện ngay trên website khách), sửa cấu hình, **Retire/Reactivate** (không xóa; máy đang chơi không ngừng dùng được).
- **Maintenance**: đưa máy **Available** vào bảo trì (mô tả lỗi) → máy không mở phiên được; **Mark fixed** → Available, ghi ngày bảo trì.
- **Pricing**: thêm **giá mới có ngày hiệu lực** (không sửa giá cũ). Phiên đang chạy **giữ giá cũ** (ảnh chụp giá lúc mở phiên).

### 4.3 Kho – **Products**, **Purchase receipts**, **Stock & ledger**
- **Products**: lọc **Low stock**; thêm/sửa sản phẩm; **không có ô sửa tồn kho**. Gamer Combo (nhãn **Combo · BOM**) hiện "can make N" – số combo còn ghép được.
- **Sửa công thức combo (BOM)**: Products → Edit Gamer Combo → bảng **Recipe (BOM)**, thêm/bỏ thành phần; giá vốn combo tự tính.
- **Purchase receipts**: **New receipt** (chọn nhà cung cấp) → thêm hàng → **Mark ordered** (ngày dự kiến) → **Goods received · add to stock** (tăng tồn). Phiếu **Draft/Ordered không tăng tồn**.
- **Stock & ledger**: sổ cái kho từng sản phẩm (nhập / bán / xuất hỏng / tồn sau); **phiếu xuất** Damaged/Expired/Internal/Other.

### 4.4 **Replenishment planning** – kế hoạch nhập hàng (MRP/MPS bản nhỏ)
Công thức trên đầu trang:
**Cần nhập = MAX(0, Dự báo + Tồn tối thiểu − Tồn khả dụng − Hàng sắp về)**
- Dự báo = tiêu hao 28 ngày ÷ 4 (làm tròn lên), **gồm cả thành phần đi theo combo**.
- Tồn khả dụng = tồn − phần đã hứa cho đơn chưa giao. Hàng sắp về = phiếu **Ordered**.
- Manager sửa số lượng, chọn nhà cung cấp, tick → **Create draft purchase receipts** (mỗi nhà cung cấp 1 phiếu nháp).
- Ví dụ thật trong dữ liệu mẫu: **Sting (DR003)** đang dưới mức tối thiểu → được đề xuất nhập.

### 4.5 Nhân sự – **Employees**, **Work schedule**, **Attendance**, **Payroll**
- **Employees**: hồ sơ nhân viên, phòng ban, chức vụ; **hợp đồng** (hợp đồng mới → hợp đồng cũ tự Expired).
- **Work schedule**: lịch tuần (nhân viên × 7 ngày), thêm/hủy ca; sửa **lương giờ của ca** (ca ngày 25.000đ, ca đêm 30.000đ).
- **Attendance**: xem công theo tháng; **ghi công tay** hoặc **sửa giờ** (bắt buộc lý do).
- **Payroll**: chọn tháng **2026-10** → **Calculate** → Staff ca ngày **4.200.000**, ca đêm **5.000.000**, Manager **12.500.000**; mở từng người thêm **thưởng/khấu trừ có lý do** → **Confirm payroll** (khóa, không sửa được nữa – BR10).

### 4.6 **Staff permissions** – cấp thêm quyền cho Staff
Mỗi Staff một thẻ, tick trong **12 quyền được phép** (ví dụ `stock.view`, `customer.manage`) → **Save**. Staff đó có quyền ngay ở lần bấm tiếp theo.

### 4.7 Khách hàng & Marketing
- **Members & wallets**: **New member** (tạo tại quầy, **mật khẩu tạm hiện 1 lần**); **Adjust wallet** (cộng/trừ, **bắt buộc lý do**, không tính là nạp tiền).
- **Promotions & campaigns**: tạo mã (% hoặc số tiền; áp cho tiền chơi / đồ ăn / tất cả; mức tối thiểu; thời gian). Bảng **hiệu quả chiến dịch**: số hóa đơn dùng mã, tiền đã giảm, doanh thu. Mã **NEWYEAR5** chạy 25/12–05/01.

### 4.8 **Invoices** – hủy hóa đơn
Hóa đơn Unpaid **chưa thu đồng nào** → **Cancel this invoice** (bắt buộc lý do, lưu vào nhật ký). Hóa đơn không bao giờ bị xóa.

### 4.9 **Reports & S&OP**
| Tab | Nội dung |
|---|---|
| **Revenue & sales** | Doanh thu theo ngày/tháng (tiền chơi, đồ ăn, giảm giá); **tiền thu khác doanh thu** (nạp ví, combo trả trước là tiền nhận trước); doanh thu theo hạng; sản phẩm bán chạy |
| **Play sessions** | Số phiên, thời gian trung bình, **công suất máy**, theo khu, gói, giờ trong ngày, khách chơi nhiều |
| **Inventory** | Giá trị tồn, hàng dưới mức, nhập/xuất trong kỳ |
| **Payroll cost** | Tổng lương theo tháng |
| **S&OP** | 4 tuần: **cầu** (doanh thu, hàng bán, giờ chơi) cạnh **cung** (hàng nhập, công suất máy); kế hoạch tuần tới |

Dữ liệu mẫu: **361 đơn bán** và **1.037 phiên chơi** trong 28 ngày trước, để báo cáo có số liệu.

---

## PHẦN 5. DEMO ADMIN (đăng nhập admin@cyberzone.test)
- **Accounts**: tạo tài khoản nội bộ (Staff/Manager/Admin) với **mật khẩu tạm hiện 1 lần**; **Reset password**; **Lock/Unlock** (không tự khóa chính mình).
- **Roles & permissions**: ma trận 56 quyền × 4 vai trò, **chỉ xem** (quyết định của nhóm: phân tách trách nhiệm).
- **System settings**: sửa được thời gian giữ máy, số lần sai PIN, thời lượng combo; **khối 15 phút, múi giờ, tiền tệ chỉ xem**.
- **Audit log**: nhật ký thao tác quan trọng (nạp tiền mặt, điều chỉnh ví, hủy hóa đơn, cấp quyền, đổi cấu hình…), lọc theo hành động/người.
- Thử cho cô xem: Admin vào `/admin/sessions` hoặc `/admin/reports` → **403** – Admin không làm nghiệp vụ.

---

## PHẦN 6. KỊCH BẢN DEMO 10 PHÚT (gợi ý thứ tự)

1. **Khách** (trình duyệt 1): Home → Pricing → Machines → đăng nhập customer4 (Gold) → **Request** PC05 với mã check-in.
2. **Nhân viên** (trình duyệt 2, staff1): Dashboard (mã check-in, 1 yêu cầu chờ) → **Machine requests → Approve & start**. Bên khách: PC05 thành In Use.
3. **Khách**: **Food & drinks** → đặt 1 Gamer Combo + 1 Coca.
4. **Nhân viên**: **Food orders → Confirm → Delivered** → mở **Stock & ledger** (đăng nhập manager) thấy mì, Dasani, snack bị trừ.
5. **Nhân viên**: **Sessions → End session** → bảng tính tiền (giảm 5% Gold chỉ trên tiền giờ).
6. **Khách**: **History & invoices** → hóa đơn Unpaid → nhập PIN `123456` → **Paid**, điểm tăng.
7. **Manager**: **Reports & S&OP** → Revenue (thấy hóa đơn vừa trả), **Replenishment planning**, **Payroll** tháng 2026-10.
8. **Admin**: **Audit log** → thấy các thao tác vừa làm; thử vào trang nghiệp vụ → 403.

---

## PHẦN 7. QUY TẮC NGHIỆP VỤ (khi cô hỏi "hệ thống chặn thế nào?")

| Quy tắc | Cách thực hiện |
|---|---|
| BR01/BR13 Một máy một phiên Active | Ràng buộc UNIQUE + trigger trong database |
| BR02 Không mở phiên máy bảo trì | Trigger |
| BR04 Kết thúc sau bắt đầu | CHECK |
| BR05 Tính tiền theo thời gian và giá | BillingService: khối 15 phút làm tròn lên, giá "chụp" lúc mở phiên |
| BR06 Ví không âm · BR09 Tồn kho không âm | Sổ cái + trigger chặn |
| BR07 Doanh thu khi hóa đơn Paid | Báo cáo tính theo `paid_at` |
| BR08 Đơn hoàn tất không sửa · BR10 Bảng lương chốt không sửa | Trigger |
| BR11 Khách chỉ xem dữ liệu của mình | Mọi truy vấn lọc theo tài khoản đang đăng nhập (xem hóa đơn người khác → 404) |
| BR12 Không trả vượt / trả hai lần | Trigger + idempotency key |
| BR14 Không xóa lịch sử | Trigger chặn DELETE; dùng trạng thái Cancelled/Retired |

**Bằng chứng kiểm thử:** `04_selftest.sql` **74/74** phép thử database; bộ kiểm thử website **106 phép thử, 1.347 lần kiểm tra** (thư mục `tests/CyberZone`).

---

## PHẦN 8. XỬ LÝ SỰ CỐ KHI DEMO

| Hiện tượng | Nguyên nhân / cách xử lý |
|---|---|
| Trang không mở được | Cửa sổ `artisan serve` bị đóng → chạy lại Bước 2 |
| Lỗi kết nối database | MySQL chưa bật → bật lại |
| Combo bị mờ không chọn được | Đang ngoài khung giờ (15:00–18:00, 03:00–06:00) – đúng quy tắc |
| Khách không gửi được yêu cầu | Sai mã check-in / còn hóa đơn Unpaid / đang chơi máy khác / máy đang giữ cho lượt đặt |
| Không đặt được đồ ăn | Khách chưa có phiên chơi đang chạy |
| Không kết thúc được phiên | Còn đơn đồ ăn Waiting/Preparing → giao hoặc hủy trước |
| Không check-in được | Chưa có lịch ca hôm nay hoặc còn sớm hơn 30 phút |
| Ví khóa PIN | Sai 5 lần → chờ 15 phút, hoặc khách đặt PIN mới trong Profile |
| Bấm vào trang bị 403 | Tài khoản không có quyền – đúng thiết kế phân quyền |
