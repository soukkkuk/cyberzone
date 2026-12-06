// Trang Machines: hỏi Backend trạng thái máy mỗi 10 giây rồi cập nhật ô máy, không tải lại cả trang.
(function () {
    const board = document.getElementById('machineBoard');
    if (!board) return;

    const LABELS = { Available: 'Available', Reserved: 'Reserved', InUse: 'In Use', Maintenance: 'Maintenance' };

    function setStatusClass(el, status) {
        el.className = el.className.replace(/status-\w+/, 'status-' + status);
    }

    async function refresh() {
        try {
            const res = await fetch(board.dataset.url, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            const counts = {};

            data.machines.forEach(function (m) {
                counts[m.status] = (counts[m.status] || 0) + 1;
                const tile = board.querySelector('[data-code="' + m.code + '"]');
                if (!tile) return;
                setStatusClass(tile, m.status);
                setStatusClass(tile.querySelector('.pc-dot'), m.status);
                tile.querySelector('.pc-status').textContent = LABELS[m.status] || m.status;
                tile.querySelector('.pc-mine').hidden = !m.mine;
                const requestBtn = tile.querySelector('.pc-request');
                if (requestBtn) requestBtn.hidden = m.status !== 'Available';
            });

            document.querySelectorAll('[data-count]').forEach(function (el) {
                el.textContent = counts[el.dataset.count] || 0;
            });
            document.getElementById('lastUpdated').textContent = data.updated_at;
        } catch (e) {
            // Mất mạng tạm thời: giữ nguyên dữ liệu cũ, lần sau thử lại
        }
    }

    setInterval(refresh, 10000);
})();
