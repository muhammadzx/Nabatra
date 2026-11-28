const nav = document.querySelector('#main-nav');
const menu = document.querySelector('.menu');
const landingHeader = document.querySelector('.landing .tourism-header');

if (landingHeader) {
    const updateLandingHeader = () => landingHeader.classList.toggle('is-scrolled', window.scrollY > 12);
    addEventListener('scroll', updateLandingHeader, {passive: true});
    updateLandingHeader();
}

menu?.addEventListener('click', () => {
    menu.setAttribute('aria-expanded', String(nav.classList.toggle('open')));
});
document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && nav?.classList.contains('open')) {
        nav.classList.remove('open');
        menu.setAttribute('aria-expanded', 'false');
        menu.focus();
    }
});

const motion = matchMedia('(prefers-reduced-motion: reduce)');
const landingSections = document.querySelectorAll('.landing #main > section.section:not(.hero)');

if (landingSections.length && 'IntersectionObserver' in window) {
    const activeSections = new Set();
    const parallaxTargets = new Map();
    let scrollFrame = 0;

    const updateParallax = () => {
        scrollFrame = 0;
        if (motion.matches) return;

        const viewport = window.innerHeight;
        const limit = viewport < 600 || window.innerWidth < 700 ? 24 : 48;
        const offsets = [...activeSections].map(section => {
            const bounds = section.getBoundingClientRect();
            const center = bounds.top + bounds.height / 2;
            const progress = (viewport / 2 - center) / (viewport * .65);
            const travel = Math.min(limit, bounds.height * .15);
            const offset = Math.max(-1, Math.min(1, progress)) * travel;

            return [parallaxTargets.get(section), offset];
        });
        for (const [target, offset] of offsets) {
            target.style.setProperty('--landing-parallax-offset', `${offset.toFixed(2)}px`);
        }
    };
    const scheduleParallax = () => {
        if (!scrollFrame) scrollFrame = requestAnimationFrame(updateParallax);
    };
    const sectionObserver = new IntersectionObserver(entries => {
        for (const entry of entries) {
            const section = entry.target;
            if (entry.intersectionRatio >= .12) {
                section.classList.remove('landing-scroll-pending');
                if (parallaxTargets.has(section)) activeSections.add(section);
            } else {
                activeSections.delete(section);
            }
        }
        scheduleParallax();
    }, {threshold: .12});

    for (const section of landingSections) {
        const target = section.querySelector('[data-scroll-parallax]');
        if (target) parallaxTargets.set(section, target);
        section.classList.add('landing-scroll-section');
        if (section.getBoundingClientRect().top >= window.innerHeight * .82) {
            section.classList.add('landing-scroll-pending');
        }
        sectionObserver.observe(section);
    }

    addEventListener('scroll', scheduleParallax, {passive: true});
    addEventListener('resize', scheduleParallax);
    motion.addEventListener('change', scheduleParallax);
}

const destinationsBanner = document.querySelector('.destinations-banner');
const destinationSort = document.querySelector('#destination-sort');
destinationSort?.addEventListener('change', () => destinationSort.form.requestSubmit());

if (destinationsBanner) {
    const wideScreen = matchMedia('(min-width: 601px)');
    let frame = 0;

    const updateBanner = () => {
        frame = 0;
        const offset = !motion.matches && wideScreen.matches ? Math.min(24, window.scrollY * 0.14) : 0;
        destinationsBanner.style.setProperty('--destinations-scroll', `${offset}px`);
    };
    const scheduleBanner = () => {
        if (!frame) frame = requestAnimationFrame(updateBanner);
    };

    addEventListener('scroll', scheduleBanner, {passive: true});
    motion.addEventListener('change', scheduleBanner);
    wideScreen.addEventListener('change', scheduleBanner);
    updateBanner();
}

const hero = document.querySelector('.hero-image');
const heroControls = document.querySelector('.hero-slider-controls');

if (hero && heroControls) {
    const slides = [...hero.querySelectorAll('.hero-slide')];
    const locationLabel = document.querySelector('[data-hero-location]');
    const pauseButton = heroControls.querySelector('[data-hero-pause]');
    let current = 0;
    let paused = motion.matches;
    let timer;

    function showSlide(step) {
        slides[current].classList.remove('is-active');
        current = (current + step + slides.length) % slides.length;
        slides[current].classList.add('is-active');
        locationLabel.textContent = slides[current].dataset.location;
    }

    function syncPlayback() {
        clearInterval(timer);
        pauseButton.textContent = paused ? '▶' : 'Ⅱ';
        pauseButton.setAttribute('aria-label', paused ? 'Play slides' : 'Pause slides');
        if (!paused && !document.hidden) {
            timer = setInterval(() => showSlide(1), 6500);
        }
    }

    heroControls.querySelector('[data-hero-previous]').addEventListener('click', () => {
        showSlide(-1);
        syncPlayback();
    });
    heroControls.querySelector('[data-hero-next]').addEventListener('click', () => {
        showSlide(1);
        syncPlayback();
    });
    pauseButton.addEventListener('click', () => {
        paused = !paused;
        syncPlayback();
    });
    motion.addEventListener('change', () => {
        paused = motion.matches;
        syncPlayback();
    });
    document.addEventListener('visibilitychange', syncPlayback);
    heroControls.hidden = false;
    syncPlayback();
}

const terrain = document.querySelector('#terrain');
if (hero && !motion.matches && 'IntersectionObserver' in window) {
    document.documentElement.classList.add('js');
    const observer = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add('visible');
                observer.unobserve(entry.target);
            }
        });
    });
    document.querySelectorAll('.reveal').forEach(node => observer.observe(node));
    let pending = false;
    addEventListener('scroll', () => {
        if (pending || motion.matches) return;
        pending = true;
        requestAnimationFrame(() => {
            hero.style.setProperty('--scroll', Math.min(scrollY * .18, 130) + 'px');
            pending = false;
        });
    }, {passive: true});
    terrain.addEventListener('pointermove', event => {
        if (motion.matches || event.pointerType === 'touch') return;
        const box = terrain.getBoundingClientRect();
        terrain.style.setProperty('--rx', ((event.clientY - box.top) / box.height - .5) * -5 + 'deg');
        terrain.style.setProperty('--ry', ((event.clientX - box.left) / box.width - .5) * 7 + 'deg');
    });
    terrain.addEventListener('pointerleave', () => {
        terrain.style.setProperty('--rx', '0deg');
        terrain.style.setProperty('--ry', '0deg');
    });
}

document.querySelectorAll('[data-service-choice]').forEach(select => {
    const resource = select.form.querySelector('[data-service-resource]');
    const showOptions = () => {
        for (const option of resource.options) {
            option.hidden = Boolean(option.value && option.dataset.service !== select.value);
            if (option.selected && option.hidden) resource.value = '';
        }
    };
    select.addEventListener('change', showOptions);
    showOptions();
});
document.querySelectorAll('[data-print]').forEach(button => button.addEventListener('click', () => window.print()));

function bindRefundForms() {
 document.querySelectorAll('[data-refund-form]').forEach(form => {
    if (form.dataset.refundBound) return;
    form.dataset.refundBound = '1';
    const update = () => {
        const input = form.elements.refund_rate;
        const output = form.querySelector('[data-refund-preview]');
        input.disabled = form.elements.status.value === 'rejected';
        if (input.disabled) {
            output.textContent = 'No refund will be issued.';
            return;
        }
        const rate = Number(input.value);
        if (!(rate > 0 && rate <= 100)) {
            output.textContent = 'Enter a percentage above 0 and up to 100.';
            return;
        }
        const total = Number(form.dataset.total);
        const commission = Number(form.dataset.commission) / 100;
        const refund = Math.round(total * rate * 10) / 1000;
        const platform = Math.round(refund * commission * 1000) / 1000;
        const provider = refund - platform;
        output.textContent = 'Tourist refund: JOD ' + refund.toFixed(3) + ' · Provider deduction: JOD ' + provider.toFixed(3) +
            ' · Platform deduction: JOD ' + platform.toFixed(3);
    };
    form.addEventListener('input', update);
    update();
 });
}
bindRefundForms();
document.addEventListener('admin:content-updated', bindRefundForms);

const planner = document.querySelector('[data-trip-planner]');
if (planner) {
    const steps = [...planner.querySelectorAll('[data-plan-step]')];
    const progress = planner.querySelector('[data-plan-progress]');
    const next = planner.querySelector('[data-plan-next]');
    const back = planner.querySelector('[data-plan-back]');
    const submit = planner.querySelector('[data-plan-submit]');
    const mode = planner.elements.planning_type;
    let current = 0;

    const refresh = (focus = false) => {
        const guided = mode.value === 'ai';
        steps.forEach((step, index) => { step.hidden = guided ? index !== current : index > 1; });
        progress.hidden = !guided;
        progress.textContent = 'Step ' + (current + 1) + ' of ' + steps.length;
        back.hidden = !guided || current === 0;
        next.hidden = !guided || current === steps.length - 1;
        submit.hidden = guided && current !== steps.length - 1;
        submit.textContent = guided ? 'Generate itinerary' : 'Create itinerary';
        if (guided && current === 6) {
            const value = new FormData(planner);
            planner.querySelector('[data-plan-summary]').textContent =
                value.get('title') + ' · ' + value.get('start_date') + ' to ' + value.get('end_date') + ' · ' +
                value.get('travelers_count') + ' travelers · Budget ' + (value.get('budget') || 'open') + ' JOD · ' +
                (value.getAll('interests[]').join(', ') || 'Open to suggestions') + ' · ' +
                (value.get('needs_guide') || value.get('guide_with_vehicle') ? 'Guide preference: ' + (value.get('preferred_language') || 'Any language') : 'Independent travel');
        }
        if (focus) steps[current].querySelector('h3').focus();
    };
    const advance = () => {
        for (const field of steps[current].querySelectorAll('input, select')) {
            if (!field.reportValidity()) return;
        }
        if (current === 0 && planner.elements.end_date.value < planner.elements.start_date.value) {
            const date = planner.elements.end_date;
            date.setCustomValidity('Choose an end date on or after your arrival.');
            date.reportValidity();
            date.setCustomValidity('');
            return;
        }
        current = Math.min(current + 1, steps.length - 1);
        refresh(true);
    };
    mode.addEventListener('change', () => { current = 0; refresh(); });
    next.addEventListener('click', advance);
    back.addEventListener('click', () => { current--; refresh(true); });
    planner.addEventListener('submit', event => {
        if (mode.value === 'ai' && current < steps.length - 1) {
            event.preventDefault();
            advance();
        }
    });
    refresh();
}

const adminChart = document.querySelector('[data-admin-chart]');
if (adminChart && window.Chart) {
    const counts = JSON.parse(adminChart.dataset.adminChart);
    const colors = getComputedStyle(adminChart);
    const textColor = colors.getPropertyValue('--theme-text').trim();
    const borderColor = colors.getPropertyValue('--theme-border').trim();
    const accent = colors.getPropertyValue('--theme-copper').trim();
    new window.Chart(adminChart, {
        type: 'bar',
        data: { labels: Object.keys(counts), datasets: [{ data: Object.values(counts), backgroundColor: accent, maxBarThickness: 19, borderRadius: 4 }] },
        options: {
            indexAxis: 'y', maintainAspectRatio: false, animation: false, plugins: { legend: { display: false } },
            scales: {
                x: { beginAtZero: true, ticks: { precision: 0, color: textColor }, grid: { color: borderColor } },
                y: { ticks: { color: textColor }, grid: { display: false } },
            },
        },
    });
}
