import { prependCommunityPost } from './community-comments.js';

const dialog = document.querySelector('#community-compose');
const form = dialog.querySelector('form');
const body = dialog.querySelector('.community-compose__body');
const publish = form.querySelector('[type="submit"]');
const closeButtons = [...form.querySelectorAll('[data-close-composer]')];
const input = form.querySelector('[data-photo-input]');
const photoZone = form.querySelector('[data-photo-zone]');
const previews = form.querySelector('[data-photo-preview]');
const count = form.querySelector('[data-photo-count]');
const addButton = form.querySelector('[data-add-photos]');
const notice = document.querySelector('[data-composer-notice]');
const photos = [];
let busy = false;

function updatePublish() {
    publish.disabled = busy || !form.elements.title.value.trim() || !form.elements.content.value.trim();
}

function showFieldError(field, message = '') {
    const error = form.querySelector(`[data-field-error="${field}"]`);
    const control = field === 'images' ? addButton : form.elements.namedItem(field);
    if (!error) return;
    error.textContent = message;
    error.hidden = !message;
    if (message) control.setAttribute('aria-invalid', 'true');
    else control.removeAttribute('aria-invalid');
}

function renderPhotos() {
    previews.replaceChildren();
    for (const [index, photo] of photos.entries()) {
        const card = document.createElement('div');
        const image = document.createElement('img');
        image.src = photo.url;
        image.alt = photo.file.name;
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.textContent = 'Remove';
        remove.setAttribute('aria-label', `Remove ${photo.file.name}`);
        remove.addEventListener('click', () => {
            URL.revokeObjectURL(photo.url);
            photos.splice(index, 1);
            showFieldError('images');
            renderPhotos();
            addButton.focus();
        });
        card.append(image, remove);
        previews.append(card);
    }
    count.textContent = `Photos · ${photos.length} of 4 selected`;
    count.hidden = previews.hidden = photos.length === 0;
    photoZone.classList.toggle('has-photos', photos.length > 0);
    addButton.hidden = photos.length >= 4;
    form.querySelector('[data-photo-button-label]').textContent = photos.length ? '+ Add more' : 'Click to upload photos';
    form.querySelector('[data-photo-hint]').hidden = photos.length > 0;
}

function addPhotos(files) {
    let error = '';
    for (const file of files) {
        if (photos.length >= 4) {
            error = 'You can add up to 4 photos.';
            break;
        }
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            error = 'Choose JPG, PNG or WEBP images.';
        } else if (file.size > 4 * 1024 * 1024 || file.size === 0) {
            error = 'Each image must be between 1 byte and 4 MB.';
        } else {
            photos.push({ file, url: URL.createObjectURL(file) });
        }
    }
    showFieldError('images', error);
    renderPhotos();
}

function setBusy(value) {
    busy = value;
    body.inert = value;
    closeButtons.forEach(button => { button.disabled = value; });
    form.querySelector('.community-compose__spinner').hidden = !value;
    form.querySelector('[data-publish-label]').textContent = value ? 'Publishing…' : 'Publish post';
    updatePublish();
}

document.querySelector('[data-open-community-composer]').addEventListener('click', () => dialog.showModal());
closeButtons.forEach(button => button.addEventListener('click', () => dialog.close()));
dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
form.addEventListener('input', event => {
    showFieldError(event.target.name);
    updatePublish();
});
addButton.addEventListener('click', () => input.click());
input.addEventListener('change', () => {
    addPhotos(input.files);
    input.value = '';
});
photoZone.addEventListener('dragover', event => {
    event.preventDefault();
    photoZone.classList.add('is-dragging');
});
photoZone.addEventListener('dragleave', event => {
    if (!photoZone.contains(event.relatedTarget)) photoZone.classList.remove('is-dragging');
});
photoZone.addEventListener('drop', event => {
    event.preventDefault();
    photoZone.classList.remove('is-dragging');
    if (!busy) addPhotos(event.dataTransfer.files);
});

form.addEventListener('submit', async event => {
    event.preventDefault();
    if (publish.disabled) return;

    for (const error of form.querySelectorAll('[data-field-error]')) showFieldError(error.dataset.fieldError);
    const status = form.querySelector('[data-compose-error]');
    status.hidden = true;
    const data = new FormData(form);
    for (const { file } of photos) data.append('images[]', file);
    setBusy(true);
    let firstError;

    try {
        const response = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json' }, body: data });
        const result = await response.json();
        if (!response.ok) {
            if (!result.errors) throw new Error(result.message || 'Could not publish. Please try again.');
            for (const [field, messages] of Object.entries(result.errors)) {
                const key = field.split('.')[0];
                showFieldError(key, messages[0]);
                firstError ??= key === 'images' ? addButton : form.elements.namedItem(key);
            }
            return;
        }
        photos.splice(0).forEach(photo => URL.revokeObjectURL(photo.url));
        form.reset();
        renderPhotos();
        dialog.close();
        if (result.html) prependCommunityPost(result.html);
        else {
            notice.textContent = result.message;
            notice.hidden = false;
        }
    } catch (error) {
        status.textContent = error instanceof SyntaxError ? 'Could not publish. Please try again.' : error.message;
        status.hidden = false;
        status.scrollIntoView({ block: 'nearest' });
    } finally {
        setBusy(false);
        firstError?.focus();
    }
});

updatePublish();
