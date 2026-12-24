/* myTLU batch UI. All credentials stay in page memory. No browser storage. */
(() => {
    const init = () => {
        const app = document.getElementById('mytlu-bulk');
        if (!app) { return; }
        const byId = id => document.getElementById(id);
        const token = byId('bulk-token');
        const semester = byId('bulk-semester');
        const category = byId('bulk-category');
        const createusers = byId('bulk-createusers');
        const filter = byId('bulk-filter');
        const search = byId('bulk-search');
        createusers.checked = false;
        const buttons = ['scan', 'select', 'clear', 'preview', 'apply', 'stop'].reduce((out, key) => {
            out[key] = byId('bulk-' + key); return out;
        }, {});
        let busy = false;
        let stop = false;
        let snapshot = '';
        let scannedSemester = '';
        let rows = [];
        const canSelect = row => row.status === 'ready' && Number(row.source.studentCount) > 0;
        const selectedRows = () => rows.filter(row => canSelect(row) && row.checkbox.checked);
        const progress = text => { byId('bulk-progress').textContent = text; };
        const updateSelection = () => {
            const selected = selectedRows();
            const visible = rows.filter(row => row.visible);
            const available = visible.filter(canSelect);
            const selectedHidden = selected.filter(row => !row.visible).length;
            buttons.select.disabled = busy || !snapshot || !available.length;
            buttons.select.textContent = available.length && available.every(row => row.checkbox.checked)
                ? `Bỏ chọn ${available.length} lớp đang hiển thị`
                : `Chọn ${available.length || ''} lớp đang hiển thị`;
            buttons.clear.disabled = busy || !selected.length;
            buttons.preview.disabled = busy || !snapshot || !selected.length;
            buttons.apply.disabled = busy || !snapshot || !selected.length;
            buttons.preview.textContent = selected.length ? `Xem trước ${selected.length} lớp đã chọn` : 'Xem trước ghi danh các lớp đã chọn';
            buttons.apply.textContent = selected.length ? `Ghi danh ${selected.length} lớp đã chọn` : 'Ghi danh các lớp đã chọn';
            byId('bulk-visible-count').textContent = rows.length
                ? `Hiển thị ${visible.length}/${rows.length} lớp · Đã chọn ${selected.length} lớp` +
                    (selectedHidden ? ` (${selectedHidden} lớp ngoài bộ lọc hiện tại).` : '.')
                : 'Chưa có danh sách lớp.';
        };
        const searchText = value => String(value || '').toLowerCase().normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/\s+/g, ' ').trim();
        const applyFilters = () => {
            const query = searchText(search.value);
            const idParts = query.split(/[,\s]+/).filter(Boolean);
            const ids = idParts.length > 1 && idParts.every(id => /^\d+$/.test(id)) ? new Set(idParts) : null;
            for (const row of rows) {
                const type = filter.value;
                const statusMatch = type === 'all' ||
                    (type === 'selectable' && canSelect(row)) ||
                    (type === 'unmatched' && row.status === 'unmatched') ||
                    (type === 'review' && ['ambiguous', 'conflict'].includes(row.status)) ||
                    (type === 'empty' && row.status === 'ready' && Number(row.source.studentCount) === 0) ||
                    (type === 'selected' && row.checkbox.checked);
                const queryMatch = !query || (ids ? ids.has(String(row.courseid)) : row.searchText.includes(query));
                row.visible = Boolean(statusMatch && queryMatch);
                row.tr.hidden = !row.visible;
            }
            updateSelection();
        };
        const controls = value => {
            busy = value;
            semester.disabled = value;
            category.disabled = value;
            createusers.disabled = value;
            filter.disabled = value;
            search.disabled = value;
            buttons.scan.disabled = value;
            buttons.stop.disabled = !value;
            for (const row of rows) {
                row.checkbox.disabled = value || !canSelect(row);
            }
            updateSelection();
        };
        const request = async (operation, extra = {}) => {
            const credential = token.value.trim();
            if (!/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/.test(credential)) {
                throw new Error('Hãy dán lại access token JWT hợp lệ vào ô token.');
            }
            const body = new URLSearchParams({operation, semester: semester.value.trim(),
                sesskey: byId('bulk-sesskey').value, accesstoken: credential, ...extra});
            const response = await fetch(app.dataset.endpoint, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'}, body,
            });
            let result;
            try { result = await response.json(); } catch (_) {
                throw new Error('Phản hồi chưa hợp lệ. Kiểm tra phiên đăng nhập Moodle hoặc Gateway rồi thử lại.');
            }
            if (!response.ok || !result.ok) { throw new Error(result.error || 'Yêu cầu chưa thành công.'); }
            return result.data;
        };
        const invalidate = () => {
            if (!busy && snapshot) {
                snapshot = '';
                rows.forEach(row => { row.checkbox.checked = false; });
                controls(false);
                progress('Phạm vi đã thay đổi. Hãy đối chiếu lại trước khi ghi danh.');
            }
        };
        semester.addEventListener('change', invalidate);
        category.addEventListener('change', invalidate);
        filter.addEventListener('change', applyFilters);
        search.addEventListener('input', applyFilters);
        buttons.stop.addEventListener('click', () => {
            stop = true;
            progress('Sẽ dừng khi yêu cầu đang chạy hoàn tất. Các lớp đã ghi danh được giữ nguyên.');
        });
        const render = report => {
            const fragment = document.createDocumentFragment();
            const ordered = [...report.rows].sort((a, b) => {
                const order = item => canSelect(item) ? 0 : item.status === 'ready' ? 1 : 2;
                return order(a) - order(b);
            });
            rows = ordered.map(row => {
                const tr = document.createElement('tr');
                if (canSelect(row)) { tr.className = 'mytlu-selectable'; }
                const select = document.createElement('input');
                select.type = 'checkbox';
                select.className = 'form-check-input mytlu-select';
                select.setAttribute('aria-label', 'Chọn lớp ' + row.source.courseClassCode);
                select.disabled = !canSelect(row);
                const first = document.createElement('td');
                if (canSelect(row)) {
                    first.append(select);
                } else {
                    const unavailable = document.createElement('span');
                    unavailable.className = 'mytlu-unavailable';
                    unavailable.textContent = row.status === 'ready' ? 'Chưa có sinh viên' : 'Chưa chọn được';
                    unavailable.setAttribute('title', row.reasonlabel);
                    first.append(unavailable);
                }
                tr.append(first);
                const status = row.status === 'ready' ? 'Đã khớp với Moodle' :
                    row.status === 'unmatched' ? 'Chưa tìm thấy khóa học Moodle' : 'Cần kiểm tra lại';
                for (const text of [row.source.courseClassCode, row.source.displayName || row.source.courseClassName,
                    row.courseid ? row.coursename + ' / ID ' + row.courseid :
                        (row.candidates.length ? 'ID cần rà soát: ' + row.candidates.join(', ') : ''),
                    status + ' — ' + row.reasonlabel, String(row.source.studentCount)]) {
                    const td = document.createElement('td'); td.textContent = text; tr.append(td);
                }
                const result = document.createElement('td'); result.textContent = 'Chưa xử lý'; tr.append(result);
                fragment.append(tr);
                select.addEventListener('change', applyFilters);
                return {...row, checkbox: select, resultCell: result, tr, visible: false,
                    searchText: searchText([row.source.courseClassCode, row.source.displayName,
                        row.source.courseClassName, row.coursename, row.courseid].join(' '))};
            });
            byId('bulk-result-body').replaceChildren(fragment);
            const counts = rows.reduce((out, row) => {out[row.status] = (out[row.status] || 0) + 1; return out;}, {});
            byId('bulk-summary').textContent = `API ${rows.length} lớp · Moodle trong phạm vi ${report.localcount} khóa · ` +
                `Đã khớp với Moodle ${counts.ready || 0} · Chưa tìm thấy ${counts.unmatched || 0} · ` +
                `Cần rà soát ${(counts.ambiguous || 0) + (counts.conflict || 0)}.`;
            applyFilters();
        };
        buttons.scan.addEventListener('click', async () => {
            if (busy) { return; }
            if (Number(category.value) < 1) { progress('Hãy chọn đúng danh mục học kỳ trên Moodle.'); return; }
            snapshot = ''; rows = []; stop = false;
            filter.value = 'selectable';
            byId('bulk-result-body').replaceChildren(); byId('bulk-summary').textContent = '';
            controls(true);
            try {
                const catalog = [];
                let total = null;
                for (let page = 1; ; page++) {
                    if (stop) { throw new Error('Đã dừng đọc danh mục. Chưa ghi danh sinh viên.'); }
                    progress(`Đang đọc trang API ${page}…`);
                    const data = await request('scan', {pagenum: String(page)});
                    if (total === null) { total = data.total; }
                    if (data.total !== total || total > 20000 || data.items.length > 100) {
                        throw new Error('Tổng danh sách API thay đổi hoặc vượt giới hạn đọc. Hãy chạy đối chiếu lại.');
                    }
                    catalog.push(...data.items);
                    progress(`Đã đọc ${catalog.length}/${total} lớp API.`);
                    if (catalog.length === total) { break; }
                    if (!data.items.length || catalog.length > total) {
                        throw new Error('Danh sách phân trang chưa đầy đủ. Chưa thực hiện đối chiếu.');
                    }
                }
                if (stop) { throw new Error('Đã dừng. Chưa ghi danh sinh viên.'); }
                progress('Đang đối chiếu với khóa học Moodle…');
                const report = await request('match', {categoryroot: category.value,
                    total: String(catalog.length), catalog: JSON.stringify(catalog)});
                snapshot = report.snapshot; scannedSemester = semester.value.trim();
                render(report);
                progress('Đã đối chiếu. Bảng đang hiển thị các lớp có thể chọn. Tích ô ở cột Chọn hoặc bấm Chọn các lớp đang hiển thị, rồi xem trước ghi danh.');
            } catch (error) { progress(error.message); } finally { controls(false); }
        });
        buttons.select.addEventListener('click', () => {
            if (busy) { return; }
            const available = rows.filter(row => row.visible && canSelect(row));
            const check = !available.every(row => row.checkbox.checked);
            available.forEach(row => {row.checkbox.checked = check;});
            applyFilters();
        });
        buttons.clear.addEventListener('click', () => {
            if (busy) { return; }
            rows.forEach(row => {row.checkbox.checked = false;});
            applyFilters();
        });
        const process = async apply => {
            if (busy || !snapshot || semester.value.trim() !== scannedSemester) { return; }
            const selected = selectedRows();
            if (!selected.length) { progress('Hãy tích ô Chọn ở ít nhất một lớp đã khớp với Moodle và có sinh viên.'); return; }
            stop = false; controls(true);
            let completed = 0, failed = 0, enrolled = 0, existing = 0, skipped = 0, created = 0;
            for (const row of selected) {
                if (stop) { break; }
                progress(`${apply ? 'Đang ghi danh' : 'Đang xem trước'} lớp ${completed + failed + 1}/${selected.length}…`);
                row.resultCell.textContent = 'Đang xử lý…';
                try {
                    const data = await request(apply ? 'apply' : 'preview', {snapshot,
                        classuuid: row.source.dtsUuidKey, createusers: createusers.checked ? '1' : '0'});
                    row.resultCell.textContent = `${apply ? 'Đã thực hiện' : 'Dự kiến'} · ` +
                        `Ghi danh mới ${data.enrolled} · Đã có ${data.existing} · ` +
                        `Tài khoản mới ${data.createdusers} · Chưa xử lý ${data.skipcount}`;
                    enrolled += data.enrolled; existing += data.existing;
                    skipped += data.skipcount; created += data.createdusers; completed++;
                } catch (error) {
                    failed++; row.resultCell.textContent = error.message;
                    // A failed Gateway may affect all remaining classes. Preserve completed work.
                    stop = true;
                }
            }
            controls(false);
            progress(`${apply ? 'Kết quả ghi danh' : 'Kết quả xem trước'} · Hoàn tất ${completed}/${selected.length} lớp · ` +
                `Lỗi ${failed} · Ghi danh mới ${enrolled} · Đã có ${existing} · ` +
                `Tài khoản mới ${created} · Chưa xử lý ${skipped}` + (stop ? ' · Đã dừng.' : '.'));
        };
        buttons.preview.addEventListener('click', () => process(false));
        buttons.apply.addEventListener('click', () => process(true));
        window.addEventListener('beforeunload', event => {
            if (busy) {event.preventDefault(); event.returnValue = '';}
        });
        window.addEventListener('pageshow', () => { if (!busy) { createusers.checked = false; } });
        controls(false);
    };
    if (document.readyState === 'loading') {document.addEventListener('DOMContentLoaded', init);} else {init();}
})();
