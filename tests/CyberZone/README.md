# Kiểm thử tự động CyberZone

106 phép thử (17 file, 1.347 lần kiểm tra) cho toàn bộ chức năng website: đăng nhập và phân quyền, yêu cầu máy, ví, phiên chơi và tính tiền,
đơn đồ ăn và trừ kho, combo BOM, kế hoạch nhập hàng, nhân sự và lương, khuyến mãi, Admin, báo cáo, tích điểm, đặt trước máy, hủy hóa đơn.

## An toàn dữ liệu
- Các phép thử chạy trên database **riêng** `cyberzone_test`, **không bao giờ** chạm database thật `cyberzone`.
- Mỗi phép thử chạy trong một transaction và được **hoàn tác (rollback)** khi xong.
- `cyberzone_test` được dựng từ các file SQL chính thức 01, 02, 03, 05, 06, 07 (không có dữ liệu mẫu 08, 09).
  Công cụ dựng tự đổi tên database và **dừng ngay** nếu còn dòng nào trỏ tới `cyberzone`.

## Cách chạy (PowerShell, thư mục `C:\xampp\htdocs\cyberzone`)

1) Dựng (hoặc dựng lại) database kiểm thử. Làm lần đầu, và mỗi khi file SQL thay đổi:

```powershell
$env:DB_DATABASE="cyberzone_test"; C:\xampp\php\php.exe artisan tinker --execute="require base_path('tests/CyberZone/tools/build_testdb.php');"; Remove-Item Env:DB_DATABASE
```

Kết quả mong đợi: các dòng `01_schema.sql: ran ...` đến `07_bom.sql: ran ...`, rồi `test db = cyberzone_test, triggers = 38`.

2) Chạy toàn bộ phép thử:

```powershell
C:\xampp\php\php.exe vendor\bin\phpunit -c phpunit.cyberzone.xml
```

Kết quả mong đợi: `OK (106 tests, 1347 assertions)`.

Chạy một file: thêm đường dẫn, ví dụ `... -c phpunit.cyberzone.xml tests\CyberZone\BomTest.php`.

3) (Tùy chọn) Chạy selftest của database THẬT (04_selftest.sql, tự rollback):

```powershell
C:\xampp\php\php.exe artisan tinker --execute="require base_path('tests/CyberZone/tools/run_selftest.php');"
```

Dòng cuối mong đợi: `999 | TOTAL: 74 passed, 0 failed | ALL OK`.

Nếu thư mục chứa file SQL không phải `C:\My work sk\WebZone`, đặt trước: `$env:CZ_SQL_DIR="đường\dẫn\khác"`.

## Lưu ý
- KHÔNG dùng `php artisan test` hoặc `phpunit.xml` mặc định của Laravel: chúng dùng SQLite trong bộ nhớ, không có cấu trúc CyberZone.
- KHÔNG chạy `php artisan migrate` hoặc `php artisan db:seed`: cấu trúc database do các file SQL quản lý.
- `tools/gen_demo_sales.php`, `tools/gen_demo_sessions.php` là chương trình đã sinh ra file 08 và 09 (mô phỏng có hạt giống cố định).
