// Sơ đồ phòng máy (Dashboard):
//  - đồng hồ thời gian chơi chạy mỗi giây (tính ở trình duyệt)
//  - mỗi 15 giây hỏi Backend tiền tạm tính; nếu trạng thái máy đổi thì tải lại trang
(function () {
    const floor = document.getElementById('floor');
    if (!floor) return;

    function pad(n) { return String(n).padStart(2, '0'); }

    function tick() {
        floor.querySelectorAll('[data-started]').forEach(function (el) {
            const s = Math.max(0, Math.floor((Date.now() - new Date(el.dataset.started).getTime()) / 1000));
            el.textContent = pad(Math.floor(s / 3600)) + ':' + pad(Math.floor(s / 60) % 60) + ':' + pad(s % 60);
        });
    }
    tick();
    setInterval(tick, 1000);

    setInterval(async function () {
        try {
            const res = await fetch(floor.dataset.url, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            let changed = false;
            data.machines.forEach(function (m) {
                const card = floor.querySelector('[data-code="' + m.code + '"]');
                if (!card) return;
                if (card.dataset.status !== m.status) changed = true;
                const est = card.querySelector('[data-estimate]');
                if (est && m.estimate !== null) est.textContent = m.estimate.toLocaleString('en-US');
            });
            document.getElementById('floorUpdated').textContent = data.updated_at;
            if (changed) location.reload();
        } catch (e) { /* thử lại lần sau */ }
    }, 15000);
})();
