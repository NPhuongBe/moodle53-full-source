(function() {
    'use strict';
    const endpoint = 'http://127.0.0.1:8082/local/mytlu/mock_receive.php';
    function init() {
        const prepare = document.getElementById('mock-prepare-form');
        if (prepare) {
            const all = prepare.querySelector('#mock-select-all');
            const boxes = Array.from(prepare.querySelectorAll('.mock-student'));
            const button = prepare.querySelector('#mock-prepare-button');
            function update() {
                const n = boxes.filter(b => b.checked).length;
                prepare.querySelector('#mock-selected-count').textContent = 'Đã chọn ' + n + ' sinh viên.';
                all.checked = n > 0 && n === boxes.length;
                all.indeterminate = n > 0 && n < boxes.length;
                button.disabled = n < 1 || n > 200;
            }
            all.addEventListener('change', () => { boxes.forEach(b => { b.checked = all.checked; }); update(); });
            boxes.forEach(b => b.addEventListener('change', update));
            update();
        }
        const form = document.getElementById('mock-send-form');
        if (!form) { return; }
        const button = form.querySelector('#mock-send-button');
        const status = document.getElementById('mock-send-status');
        const response = document.getElementById('mock-response');
        if (window.location.origin !== 'http://127.0.0.1:8082' || form.action !== endpoint) {
            button.disabled = true; status.textContent = 'Chỉ cho phép gửi tới bộ nhận local cố định.'; return;
        }
        form.addEventListener('submit', async function(event) {
            event.preventDefault();button.disabled = true;status.textContent = 'Đang gửi thử tới bộ nhận local…';
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 30000);
            try {
                const reply = await fetch(endpoint, {method:'POST', body:new FormData(form), credentials:'same-origin',
                    redirect:'error', signal:controller.signal});
                const data = await reply.json();
                response.textContent = JSON.stringify({httpCode:reply.status, ...data}, null, 2);
                const received = data.response || {};
                const summary = Number.isInteger(received.accepted) ? 'Đã nhận giả lập: ' + received.accepted + ' · Từ chối: ' + received.rejected + '.' :
                    (data.message || received.message || 'Đã nhận phản hồi.');
                status.textContent = 'HTTP ' + reply.status + (data.replayed ? ' · Gửi lại cùng mã: trả phản hồi cũ, không ghi trùng.' :
                    ' · ' + summary + ' Bấm “Tải lại nhật ký gói này” để xem bản ghi đã lưu.');
                button.textContent = 'Gửi lại cùng gói để kiểm tra chống trùng';
            } catch (error) {
                status.textContent = 'Chưa xác nhận được phản hồi từ local. Tải lại nhật ký hoặc gửi lại cùng gói để kiểm tra; mã yêu cầu được giữ nguyên.';
            } finally { clearTimeout(timeout);button.disabled = false; }
        });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
