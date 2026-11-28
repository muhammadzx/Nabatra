import {refreshTrip} from './trip-workspace.js';

const picker = document.querySelector('#trip-picker');
const find = selector => picker.querySelector(selector);
const day = find('[data-picker-day]');
const daySearch = find('[data-picker-day-search]');
const dateButtons = [...picker.querySelectorAll('[data-picker-date]')];
const tabs = [...picker.querySelectorAll('[data-picker-tab]')];
const panels = [...picker.querySelectorAll('[data-picker-panel]')];
const search = find('[data-picker-search]');
const optionsPanel = find('[data-picker-options-panel]');
const serviceForm = optionsPanel.querySelector('form');
const fields = serviceForm.elements;
const nights = find('[data-picker-nights]');
const status = find('[data-picker-options-status]');
const saveError = find('[data-picker-save-error]');
const options = find('[data-picker-options]');
const timeSearch = find('[data-picker-time-search]');
const period = find('[data-picker-period]');
const showMore = find('[data-picker-more]');
const price = find('[data-picker-price]');
const placeNote = find('[data-picker-place-note]');
const submit = find('[data-picker-submit]');
const tripStops = () => JSON.parse(document.querySelector('#trip-picker-stops').textContent);
const currency = new Intl.NumberFormat('en-JO', {maximumFractionDigits: 3});
let activeTab = 'places';
let activeKind = '';
let destination = '';
let replacementAction = '';
let replacementNotes = '';
let currentService;
let request;
let availableOptions = null;
let selectedOption = null;
const optionsPerPage = 8;
let visibleLimit = optionsPerPage;

function filterCards() {
    const panel = panels.find(entry => entry.dataset.pickerPanel === activeTab);
    const query = search.value.trim().toLowerCase();
    const matchingStops = tripStops()[day.value] || [];
    const cards = [...panel.querySelectorAll('[data-picker-card]')];
    cards.forEach(card => {
        const matchesDestination = activeTab !== 'services' || !destination || card.dataset.destination === destination;
        const matchesKind = !activeKind || activeKind.split(',').includes(card.dataset.serviceKind);
        card.hidden = !matchesDestination || !matchesKind || !card.dataset.search.toLowerCase().includes(query);
        card.style.order = activeTab === 'services' && matchingStops.includes(Number(card.dataset.destination)) ? '-1' : '0';
    });
    find('[data-picker-no-results]').hidden = activeTab === 'expense' || cards.some(card => !card.hidden);
}

function switchTab(tab, kind = '') {
    request?.abort();
    currentService = null;
    activeTab = tab;
    activeKind = kind;
    optionsPanel.hidden = true;
    find('[data-picker-day-label]').hidden = false;
    find('[data-picker-tabs]').hidden = false;
    tabs.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.pickerTab === tab && button.dataset.pickerKind === kind)));
    panels.forEach(panel => { panel.hidden = panel.dataset.pickerPanel !== tab; });
    find('[data-picker-search-label]').hidden = tab === 'expense';
    search.value = '';
    filterCards();
}

function updateConsent() {
    const hasPlace = (tripStops()[day.value] || []).includes(Number(currentService.destination));
    fields.add_destination.value = hasPlace ? '0' : '1';
    placeNote.hidden = hasPlace;
    const fee = Number(currentService.placeFee);
    placeNote.textContent = hasPlace ? '' : currentService.placeName + ' will also be added to day ' + day.value + '.'
        + (fee > 0 ? ' Estimated entry fees: JOD ' + currency.format(fee) + '.' : '');
    submit.textContent = !hasPlace ? (replacementAction ? 'Add place and replace service' : 'Add place and service')
        : replacementAction ? 'Replace service' : 'Add service';
}

function filterDays() {
    const query = daySearch.value.trim().toLowerCase();
    const dayNumber = query.match(/^day\s+(\d{1,2})$/)?.[1];
    for (const button of dateButtons) {
        const selected = button.dataset.pickerDate === day.value;
        const matches = dayNumber ? Number(button.dataset.pickerDate) === Number(dayNumber)
            : button.dataset.daySearch.toLowerCase().includes(query);
        button.hidden = !matches;
        button.setAttribute('aria-pressed', String(selected));
    }
    find('[data-picker-no-days]').hidden = dateButtons.some(button => !button.hidden);
}

function matchesTime(time) {
    let query = timeSearch.value.trim();
    if (/^\d{3,4}$/.test(query)) {
        query = query.padStart(4, '0');
        query = query.slice(0, 2) + ':' + query.slice(2);
    }
    if (/^\d:/.test(query)) query = '0' + query;
    const hour = Number(time.slice(0, 2));
    const timeOfDay = hour < 12 ? 'morning' : hour < 17 ? 'afternoon' : 'evening';
    return (!period.value || period.value === timeOfDay)
        && (time.startsWith(query) || (/^\d$/.test(query) && time.startsWith('0' + query)));
}

function selectOption(option) {
    selectedOption = option;
    fields.time.value = option?.time ?? '';
    fields.resource_id.value = option?.resource_id ?? '';
    price.textContent = option ? 'Estimated total: JOD ' + currency.format(option.total) : 'Select a time to continue';
    submit.disabled = !option;
}

function renderOptions() {
    if (!availableOptions) return;
    const matching = availableOptions.filter(option => matchesTime(option.time));
    const visible = matching.slice(0, visibleLimit);
    options.replaceChildren();
    showMore.hidden = matching.length <= visibleLimit;
    if (selectedOption && !visible.includes(selectedOption)) selectOption(null);

    if (!availableOptions.length) {
        status.textContent = 'No available options for this day. Try another day or service.';
    } else if (!matching.length) {
        status.textContent = 'No available times match your filters.';
    } else {
        status.textContent = matching.length + (matching.length === 1 ? ' available option' : ' available options')
            + ' · ' + day.selectedOptions[0].textContent.trim();
    }

    for (const option of visible) {
        const button = document.createElement('button');
        button.className = 'trip-availability__slot';
        button.type = 'button';
        button.setAttribute('aria-pressed', String(selectedOption === option));

        const time = document.createElement('strong');
        time.textContent = option.time + '–' + option.end;
        const cost = document.createElement('span');
        cost.className = 'trip-availability__slot-price';
        cost.textContent = 'JOD ' + currency.format(option.total);
        button.append(time, cost);
        if (option.resource_name) {
            const resource = document.createElement('span');
            resource.className = 'trip-availability__slot-resource';
            resource.textContent = option.resource_name + ' · up to ' + option.capacity;
            button.append(resource);
        }
        button.addEventListener('click', () => {
            options.querySelectorAll('button').forEach(choice => choice.setAttribute('aria-pressed', String(choice === button)));
            selectOption(option);
        });
        options.append(button);
    }
}

async function loadOptions() {
    request?.abort();
    request = new AbortController();
    const signal = request.signal;
    const url = new URL(currentService.optionsUrl, location.href);
    url.searchParams.set('day_number', day.value);
    if (!nights.hidden) url.searchParams.set('quantity', fields.quantity.value || '1');
    options.replaceChildren();
    availableOptions = null;
    visibleLimit = optionsPerPage;
    showMore.hidden = true;
    status.textContent = 'Checking availability…';
    selectOption(null);

    try {
        const response = await fetch(url, {signal, headers: {Accept: 'application/json'}});
        if (!response.ok) throw new Error('Availability check failed');
        const result = await response.json();
        if (signal.aborted) return;
        availableOptions = result.options.sort((left, right) => left.time.localeCompare(right.time) || left.total - right.total);
        renderOptions();
    } catch (error) {
        if (!signal.aborted) status.textContent = 'Availability could not be loaded. Go back and try again.';
    }
}

function updateDay() {
    picker.querySelectorAll('[data-picker-day-input]').forEach(input => { input.value = day.value; });
    if (currentService) {
        filterDays();
        updateConsent();
        loadOptions();
    } else {
        filterCards();
    }
}

document.addEventListener('click', event => {
    const link = event.target.closest('[data-trip-picker-day]');
    if (!link) return;
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    day.value = link.dataset.tripPickerDay;
    find('[data-trip-picker-feedback]').hidden = true;
    destination = link.dataset.pickerDestination || '';
    replacementAction = link.dataset.pickerAction || '';
    replacementNotes = link.dataset.pickerNotes || '';
    tabs.forEach(button => { button.disabled = Boolean(replacementAction) && button.dataset.pickerTab !== 'services'; });
    find('#trip-picker-title').textContent = replacementAction ? 'Change service' : 'Add to trip';
    switchTab(destination ? 'services' : 'places');
    updateDay();
    picker.showModal();
});

tabs.forEach(button => button.addEventListener('click', () => {
    if (button.dataset.pickerTab !== activeTab || button.dataset.pickerKind !== activeKind) {
        if (!replacementAction) destination = '';
        switchTab(button.dataset.pickerTab, button.dataset.pickerKind);
    }
}));
picker.querySelectorAll('[data-picker-service]').forEach(button => button.addEventListener('click', () => {
    currentService = {...button.dataset, destination: button.closest('[data-picker-card]').dataset.destination};
    serviceForm.action = replacementAction || picker.dataset.action;
    fields.service_id.value = button.dataset.pickerService;
    saveError.hidden = true;
    fields.notes.value = replacementNotes;
    fields.quantity.value = '1';
    nights.hidden = currentService.night !== '1';
    fields.quantity.disabled = nights.hidden;
    daySearch.value = '';
    timeSearch.value = '';
    period.value = '';
    find('[data-picker-service-title]').textContent = currentService.serviceName;
    panels.forEach(panel => { panel.hidden = true; });
    find('[data-picker-search-label]').hidden = true;
    find('[data-picker-day-label]').hidden = true;
    find('[data-picker-tabs]').hidden = true;
    find('[data-picker-no-results]').hidden = true;
    optionsPanel.hidden = false;
    filterDays();
    updateConsent();
    loadOptions();
    find('[data-picker-options-back]').focus();
}));

day.addEventListener('change', updateDay);
daySearch.addEventListener('input', filterDays);
dateButtons.forEach(button => button.addEventListener('click', () => {
    if (button.dataset.pickerDate === day.value) return;
    day.value = button.dataset.pickerDate;
    saveError.hidden = true;
    updateDay();
}));
for (const [field, event] of [[timeSearch, 'input'], [period, 'change']]) {
    field.addEventListener(event, () => {
        visibleLimit = optionsPerPage;
        renderOptions();
    });
}
showMore.addEventListener('click', () => {
    visibleLimit += optionsPerPage;
    renderOptions();
});
search.addEventListener('input', filterCards);
fields.quantity.addEventListener('change', loadOptions);
serviceForm.addEventListener('submit', async event => {
    event.preventDefault();
    if (submit.disabled) return;
    submit.disabled = true;
    saveError.hidden = true;
    try {
        const response = await fetch(serviceForm.action, {
            method: 'POST', body: new FormData(serviceForm), headers: {Accept: 'application/json'},
        });
        const result = await response.json();
        if (response.ok && result.redirect) {
            await refreshTrip(result.redirect, replacementAction ? 'Service updated.' : 'Service added.');
            return;
        }
        saveError.textContent = Object.values(result.errors || {})[0]?.[0] || 'The service could not be saved.';
        saveError.hidden = false;
        loadOptions();
    } catch (error) {
        saveError.textContent = 'The service could not be saved. Check your connection and try again.';
        saveError.hidden = false;
        submit.disabled = false;
    }
});
find('[data-picker-options-back]').addEventListener('click', () => {
    switchTab('services', activeKind);
    search.focus();
});
find('[data-picker-close]').addEventListener('click', () => picker.close());
picker.addEventListener('close', () => request?.abort());
