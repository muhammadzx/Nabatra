function paginateInventory(rows, matches) {
    const nav = document.querySelector('[data-inventory-pages]');
    const size = 6;
    const last = Math.ceil(matches.length / size);
    nav.hidden = last < 2;

    function show(page) {
        const visible = new Set(matches.slice((page - 1) * size, page * size));
        rows.forEach(row => {
            row.hidden = !visible.has(row);
            row.querySelector('details[open]')?.removeAttribute('open');
        });
        nav.replaceChildren();
        if (nav.hidden) return;
        function add(label, target, numbered = false) {
            const current = target === page;
            const item = document.createElement(current ? 'span' : 'button');
            item.textContent = label;
            item.className = current ? 'btn' : 'btn secondary';
            if (numbered) {
                item.classList.add('pagination__number');
                item.setAttribute('aria-label', 'Page ' + target);
            }
            if (current) {
                item.setAttribute('aria-current', 'page');
                item.tabIndex = -1;
            } else {
                item.type = 'button';
                item.onclick = () => {
                    show(target);
                    nav.querySelector('[aria-current]').focus({preventScroll: true});
                    rows.find(row => !row.hidden)?.scrollIntoView({block: 'nearest'});
                };
            }
            nav.append(item);
        }
        if (page > 1) add('Previous', page - 1);
        for (let i = 1; i <= last; i++) {
            if (last <= 7 || i === 1 || i === last || Math.abs(i - page) <= 2) add(i, i, true);
            else if (Math.abs(i - page) === 3) nav.append('…');
        }
        if (page < last) add('Next', page + 1);
    }
    show(1);
}
