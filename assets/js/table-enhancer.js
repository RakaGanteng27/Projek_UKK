document.addEventListener('DOMContentLoaded', () => {
    const isAdmin = window.location.pathname.includes('/admin/');

    // Tambahkan tombol Profil sebelum tombol Keluar jika belum ada.
    document.querySelectorAll('nav a[href$="auth/logout.php"], nav a[href*="auth/logout.php"]').forEach(logoutLink => {
        const nav = logoutLink.closest('nav');
        if (!nav || nav.querySelector('a[data-crud-profile-link]')) return;

        const hasProfilLink = Array.from(nav.querySelectorAll('a')).some(link => {
            const href = (link.getAttribute('href') || '').toLowerCase();
            const text = (link.textContent || '').trim().toLowerCase();
            return href.includes('profil.php') || text === 'profil';
        });
        if (hasProfilLink) return;

        const profileUrl = isAdmin
            ? `${window.location.pathname.match(/^.*\/admin\//)?.[0] || '/admin/'}profil.php`
            : `${window.location.pathname.match(/^.*\/peminjam\//)?.[0] || '/peminjam/'}profil.php`;

        const profile = document.createElement('a');
        profile.dataset.crudProfileLink = 'true';
        profile.href = profileUrl;
        profile.className = 'inline-flex items-center gap-1.5 px-3 py-2 bg-blue-100 hover:bg-white text-black rounded-xl text-[11px] font-semibold border border-blue-200 transition duration-150';
        profile.innerHTML = '<svg class="w-4 h-4 text-black" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg><span class="hidden sm:inline">Profil</span>';
        logoutLink.before(profile);
    });

    // Penanda visual untuk input kode yang otomatis / readonly.
    document.querySelectorAll('input[name="kode_sarana"], input[readonly]').forEach(input => {
        input.classList.add('bg-slate-100', 'text-slate-600', 'cursor-not-allowed', 'border-slate-300');
    });

    document.querySelectorAll('table').forEach((table, tableIndex) => {
        const tbody = table.querySelector('tbody');
        if (!tbody) return;

        const rows = Array.from(tbody.querySelectorAll(':scope > tr'));
        if (!rows.length) return;

        const headers = Array.from(table.querySelectorAll('thead th')).map(th => th.textContent.trim().toLowerCase());

        headers.forEach((title, index) => {
            if (/kode|id|aksi/.test(title)) {
                table.querySelectorAll(`thead th:nth-child(${index + 1})`).forEach(th => th.classList.add('whitespace-nowrap'));
                rows.forEach(row => row.querySelectorAll(`:scope > td:nth-child(${index + 1})`).forEach(td => td.classList.add('whitespace-nowrap')));
            }

            if (/keterangan|catatan/.test(title)) {
                rows.forEach(row => {
                    row.querySelectorAll(`:scope > td:nth-child(${index + 1}) span`).forEach(span => {
                        span.className = 'text-slate-700 text-xs';
                    });
                });
            }
        });

        // Soft style pada tombol aksi tanpa mengubah fungsi tombol.
        rows.forEach(row => {
            row.querySelectorAll('a, button').forEach(control => {
                const text = (control.textContent || '').trim().toLowerCase();
                const destructive = /hapus|batalkan|tolak|banned|kunci/.test(text);
                const detail = /edit|detail|lihat|bayar|proses|verifikasi|setujui|konfirmasi|ubah|ganti/.test(text);

                control.classList.remove('bg-brand-950', 'bg-black', 'bg-slate-900', 'text-white');
                if (destructive) {
                    control.className = control.className
                        .replace(/\bbg-[^\s]+/g, '')
                        .replace(/\btext-[^\s]+/g, '')
                        + ' bg-red-50 text-red-700 border border-red-200 hover:bg-red-100 rounded-lg whitespace-nowrap';
                } else if (detail) {
                    control.className = control.className
                        .replace(/\bbg-[^\s]+/g, '')
                        .replace(/\btext-[^\s]+/g, '')
                        + ' bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100 rounded-lg whitespace-nowrap';
                }
            });
        });

        // Pagination client-side 10 baris per halaman.
        const pageSize = 10;
        let currentPage = 1;
        const totalPages = Math.max(1, Math.ceil(rows.length / pageSize));

        const wrapper = table.parentElement;
        const pager = document.createElement('div');
        pager.className = 'flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 px-4 py-3 border-t border-blue-100 bg-white no-print';

        const render = () => {
            const start = (currentPage - 1) * pageSize;
            rows.forEach((row, index) => {
                row.style.display = index >= start && index < start + pageSize ? '' : 'none';
            });

            const visibleStart = rows.length ? start + 1 : 0;
            const visibleEnd = Math.min(start + pageSize, rows.length);
            pager.innerHTML = '';

            const info = document.createElement('span');
            info.className = 'text-xs text-slate-500';
            info.textContent = `Menampilkan ${visibleStart}-${visibleEnd} dari ${rows.length} data`;

            const controls = document.createElement('div');
            controls.className = 'flex items-center gap-1';

            const makeButton = (label, page, disabled = false) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = label;
                button.className = `px-3 py-1.5 rounded-lg text-xs font-bold border ${page === currentPage && label !== '‹' && label !== '›' ? 'bg-brand-700 text-white border-brand-700' : 'bg-white text-slate-600 border-blue-200'} ${disabled ? 'opacity-40 cursor-not-allowed' : 'hover:bg-blue-50'}`;
                button.disabled = disabled;
                button.addEventListener('click', () => {
                    currentPage = page;
                    render();
                    table.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                });
                return button;
            };

            controls.appendChild(makeButton('‹', Math.max(1, currentPage - 1), currentPage === 1));
            for (let page = 1; page <= totalPages; page++) {
                if (totalPages <= 7 || page === 1 || page === totalPages || Math.abs(page - currentPage) <= 1) {
                    controls.appendChild(makeButton(String(page), page));
                } else if (page === currentPage - 2 || page === currentPage + 2) {
                    const dots = document.createElement('span');
                    dots.className = 'px-1 text-xs text-slate-400';
                    dots.textContent = '...';
                    controls.appendChild(dots);
                }
            }
            controls.appendChild(makeButton('›', Math.min(totalPages, currentPage + 1), currentPage === totalPages));

            pager.appendChild(info);
            pager.appendChild(controls);
        };

        if (rows.length > 10) {
            render();
            if (wrapper && !wrapper.nextElementSibling?.hasAttribute('data-table-pagination')) {
                pager.dataset.tablePagination = 'true';
                wrapper.after(pager);
            }
        } else {
            render();
            if (wrapper && !wrapper.nextElementSibling?.hasAttribute('data-table-pagination')) {
                pager.dataset.tablePagination = 'true';
                wrapper.after(pager);
            }
        }
    });
});
