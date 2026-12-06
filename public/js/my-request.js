// Trang "My request": đếm ngược thời gian giữ máy, và hỏi Backend mỗi 5 giây.
// Khi nhân viên xác nhận / từ chối, hoặc yêu cầu hết hạn, trang tự tải lại.
(function () {
    const box = document.getElementById('requestBox');
    if (!box) return;

    const countdown = document.getElementById('countdown');
    if (countdown) {
        const expires = new Date(countdown.dataset.expires).getTime();
        const tick = function () {
            const left = Math.max(0, Math.floor((expires - Date.now()) / 1000));
            countdown.textContent = String(Math.floor(left / 60)).padStart(2, '0') + ':' + String(left % 60).padStart(2, '0');
            if (left === 0) setTimeout(function () { location.reload(); }, 1500);
            else setTimeout(tick, 1000);
        };
        tick();
    }

    setInterval(async function () {
        try {
            const res = await fetch(box.dataset.url, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            if (String(data.id || '') !== box.dataset.id || (data.status || '') !== box.dataset.status) {
                location.reload();
            }
        } catch (e) { /* thử lại lần sau */ }
    }, 5000);
})();
