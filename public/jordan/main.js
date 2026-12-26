const nav = document.querySelector('#main-nav');
const menu = document.querySelector('.menu');
const landingHeader = document.querySelector('.landing .tourism-header');
const accountOptions = document.querySelector('#tourism-account-options');

if (accountOptions) {
    const account = accountOptions.parentElement;
    const avatar = account.querySelector('.tourism-avatar');
    const setAccountOpen = open => {
        accountOptions.hidden = !open;
        avatar.setAttribute('aria-expanded', String(open));
    };

    avatar.addEventListener('click', () => setAccountOpen(accountOptions.hidden));
    document.addEventListener('click', event => {
        if (!account.contains(event.target)) setAccountOpen(false);
    });
    account.addEventListener('focusout', event => {
        if (!account.contains(event.relatedTarget)) setAccountOpen(false);
    });
    account.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || accountOptions.hidden) return;
        event.stopPropagation();
        setAccountOpen(false);
        avatar.focus();
    });
}

if (landingHeader) {
    const updateLandingHeader = () => landingHeader.classList.toggle('is-scrolled', window.scrollY > 12);
    addEventListener('scroll', updateLandingHeader, {passive: true});
    updateLandingHeader();
}

const setNavOpen = open => {
    nav?.classList.toggle('open', open);
    menu?.setAttribute('aria-expanded', String(open));
};
menu?.addEventListener('click', () => setNavOpen(!nav.classList.contains('open')));
document.addEventListener('click', event => {
    if (!nav?.contains(event.target) && !menu?.contains(event.target)) setNavOpen(false);
});
nav?.addEventListener('click', event => {
    if (event.target.closest('a')) setNavOpen(false);
});
document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && nav?.classList.contains('open')) {
        setNavOpen(false);
        menu.focus();
    }
});

const workspaceNavigation = document.querySelector('#workspace-navigation');
const workspaceDrawer = document.querySelector('#workspace-drawer');
const workspaceMenu = document.querySelector('.workspace-menu');

if (workspaceNavigation && workspaceDrawer && workspaceMenu) {
    const desktopParent = workspaceNavigation.parentElement;
    const mobile = matchMedia('(max-width: 991px)');
    const syncNavigation = () => {
        if (mobile.matches) {
            workspaceDrawer.append(workspaceNavigation);
        } else {
            if (workspaceDrawer.open) workspaceDrawer.close();
            desktopParent.prepend(workspaceNavigation);
        }
    };
    workspaceMenu.addEventListener('click', () => {
        workspaceDrawer.showModal();
        workspaceMenu.setAttribute('aria-expanded', 'true');
        document.documentElement.classList.add('workspace-drawer-open');
    });
    workspaceDrawer.querySelector('.workspace-drawer-close').addEventListener('click', () => workspaceDrawer.close());
    workspaceDrawer.addEventListener('click', event => {
        if (event.target === workspaceDrawer || event.target.closest('nav a')) workspaceDrawer.close();
    });
    workspaceDrawer.addEventListener('close', () => {
        document.documentElement.classList.remove('workspace-drawer-open');
        workspaceMenu.setAttribute('aria-expanded', 'false');
        if (mobile.matches) workspaceMenu.focus();
    });
    mobile.addEventListener('change', syncNavigation);
    syncNavigation();
}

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
    const progressLabel = planner.querySelector('[data-plan-progress-label]');
    const meter = planner.querySelector('[data-plan-meter]');
    const indicators = planner.querySelector('[data-plan-indicators]');
    const content = planner.querySelector('[data-plan-content]');
    const next = planner.querySelector('[data-plan-next]');
    const back = planner.querySelector('[data-plan-back]');
    const submit = planner.querySelector('[data-plan-submit]');
    const mode = planner.elements.planning_type;
    const page = planner.closest('.trip-planner-page');
    const savedToggle = page.querySelector('[data-plan-saved-toggle]');
    const errors = JSON.parse(planner.dataset.planErrors);
    const errorStep = steps.findIndex(step => errors.some(error => [...step.querySelectorAll('[name]')]
        .some(field => error.split('.')[0] === field.name.replace(/\[\]$/, ''))));
    const activeSteps = () => mode.value === 'ai' ? steps : steps.slice(0, 2);
    let current = Math.min(Math.max(0, errorStep), activeSteps().length - 1);
    page.classList.add('trip-planner-enhanced');
    savedToggle.hidden = false;

    const fitPlanner = () => {
        page.classList.remove('trip-planner-needs-room');
        if (content.clientHeight > 0 && content.scrollHeight > content.clientHeight + 1) {
            page.classList.add('trip-planner-needs-room');
        }
    };

    const refresh = (focus = false) => {
        const guided = mode.value === 'ai';
        const visibleSteps = activeSteps();
        const finalStep = current === visibleSteps.length - 1;
        steps.forEach((step, index) => { step.hidden = index !== current; });
        planner.querySelector('[data-guided-preference]').hidden = !guided;
        progress.hidden = false;
        progressLabel.textContent = 'Step ' + (current + 1) + ' of ' + visibleSteps.length + ' · ' + steps[current].dataset.planStep
            + ' · ' + current + ' completed';
        meter.max = visibleSteps.length;
        meter.value = current;
        indicators.replaceChildren(...visibleSteps.map((step, index) => {
            const indicator = document.createElement('li');
            const marker = document.createElement('span');
            marker.className = 'trip-planner-progress__marker';
            marker.setAttribute('aria-hidden', 'true');
            marker.textContent = index < current ? '✓' : index + 1;
            indicator.append(marker, step.dataset.planStep);
            if (index < current) {
                const completed = document.createElement('span');
                completed.className = 'sr-only';
                completed.textContent = ' completed';
                indicator.append(completed);
            }
            if (index === current) indicator.setAttribute('aria-current', 'step');
            indicator.classList.toggle('is-complete', index < current);
            return indicator;
        }));
        back.hidden = current === 0;
        next.hidden = finalStep;
        submit.hidden = !finalStep;
        submit.textContent = guided ? 'Generate itinerary' : 'Create itinerary';
        if (guided && finalStep) {
            const value = new FormData(planner);
            planner.querySelector('[data-plan-summary]').textContent =
                value.get('title') + ' · ' + value.get('start_date') + ' to ' + value.get('end_date') + ' · ' +
                value.get('travelers_count') + ' travelers · Budget ' + (value.get('budget') || 'open') + ' JOD · ' +
                (value.getAll('interests[]').join(', ') || 'Open to suggestions') + ' · Pace: ' + value.get('planning_pace') + ' · ' +
                (value.get('needs_guide') || value.get('guide_with_vehicle') ? 'Guide preference: ' + (value.get('preferred_language') || 'Any language') : 'Independent travel');
        }
        fitPlanner();
        if (focus) steps[current].querySelector('h3').focus({preventScroll: true});
    };
    const validateStep = () => {
        for (const field of steps[current].querySelectorAll('input, select')) {
            if (!field.reportValidity()) return false;
        }
        if (current === 0 && planner.elements.end_date.value < planner.elements.start_date.value) {
            const date = planner.elements.end_date;
            date.setCustomValidity('Choose an end date on or after your arrival.');
            date.reportValidity();
            date.setCustomValidity('');
            return false;
        }
        return true;
    };
    const advance = () => {
        if (!validateStep()) return;
        current = Math.min(current + 1, activeSteps().length - 1);
        refresh(true);
    };
    planner.addEventListener('change', event => {
        if (event.target.name === 'planning_type') {
            current = 0;
            refresh();
        }
    });
    next.addEventListener('click', advance);
    back.addEventListener('click', () => { current--; refresh(true); });
    planner.addEventListener('submit', event => {
        if (current < activeSteps().length - 1) {
            event.preventDefault();
            advance();
        }
    });
    savedToggle.addEventListener('click', () => {
        const showSaved = page.classList.toggle('trip-planner-show-saved');
        savedToggle.setAttribute('aria-expanded', String(showSaved));
        savedToggle.textContent = showSaved ? 'Back to planner' : 'Your trips';
        fitPlanner();
        if (showSaved) page.querySelector('#planner-saved h2').focus();
    });
    const saved = page.querySelector('#planner-saved');
    saved.addEventListener('click', async event => {
        const link = event.target.closest('[data-saved-trips-link]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (saved.hasAttribute('aria-busy')) return;
        saved.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(link.href);
            if (!response.ok) throw new Error('Saved trips request failed');
            const nextPage = new DOMParser().parseFromString(await response.text(), 'text/html')
                .querySelector('[data-saved-trips-page]');
            if (!nextPage) throw new Error('Saved trips page missing');
            nextPage.classList.add('is-entering');
            saved.querySelector('[data-saved-trips-page]').replaceWith(nextPage);
            history.replaceState(history.state, '', response.url);
            (nextPage.querySelector('[data-saved-trips-status]') || saved.querySelector('h2')).focus();
        } catch {
            window.siteToast('Could not load your trips. Try again.', true);
        } finally {
            saved.removeAttribute('aria-busy');
        }
    });
    addEventListener('resize', fitPlanner);
    document.fonts.ready.then(fitPlanner);
    refresh();
}
