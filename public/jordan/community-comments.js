const replies = new WeakMap();
const imageViewer = document.querySelector('[data-community-image-viewer]');
const viewerImage = imageViewer?.querySelector('[data-community-image-main]');
const viewerCount = imageViewer?.querySelector('[data-community-image-count]');
const viewerStage = imageViewer?.querySelector('.community-image-viewer__stage');
let viewerImages = [];
let viewerIndex = 0;

function showViewerImage(index) {
    if (!viewerImages.length || !viewerImage) return;
    viewerIndex = Math.max(0, Math.min(index, viewerImages.length - 1));
    const image = viewerImages[viewerIndex];
    viewerImage.src = image.dataset.viewCommunityImage;
    viewerImage.alt = image.dataset.imageAlt || `Post image ${viewerIndex + 1}`;
    viewerCount.textContent = `${viewerIndex + 1} / ${viewerImages.length}`;
    const previous = imageViewer.querySelector('[data-community-image-previous]');
    const next = imageViewer.querySelector('[data-community-image-next]');
    previous.hidden = viewerIndex === 0;
    next.hidden = viewerIndex === viewerImages.length - 1;
    previous.setAttribute('aria-hidden', String(previous.hidden));
    next.setAttribute('aria-hidden', String(next.hidden));
    previous.tabIndex = previous.hidden ? -1 : 0;
    next.tabIndex = next.hidden ? -1 : 0;
}

document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-view-community-image]');
    if (!trigger || !imageViewer || !viewerImage) return;

    const gallery = trigger.closest('.community-post__gallery');
    viewerImages = [...gallery.querySelectorAll('[data-view-community-image]')];
    showViewerImage(viewerImages.indexOf(trigger));
    imageViewer.showModal();
    viewerStage.focus({ preventScroll: true });
});

imageViewer?.querySelector('[data-close-community-image]')?.addEventListener('click', () => imageViewer.close());
imageViewer?.querySelector('[data-community-image-previous]')?.addEventListener('click', () => showViewerImage(viewerIndex - 1));
imageViewer?.querySelector('[data-community-image-next]')?.addEventListener('click', () => showViewerImage(viewerIndex + 1));
imageViewer?.addEventListener('click', event => {
    if (event.target === imageViewer) imageViewer.close();
});
imageViewer?.addEventListener('close', () => {
    viewerImage.removeAttribute('src');
    viewerImage.alt = '';
    viewerImages = [];
});
imageViewer?.addEventListener('keydown', event => {
    if (event.key === 'ArrowLeft') {
        event.preventDefault();
        showViewerImage(viewerIndex - 1);
    } else if (event.key === 'ArrowRight') {
        event.preventDefault();
        showViewerImage(viewerIndex + 1);
    }
});

export function prependCommunityPost(html) {
    const feed = document.querySelector('[data-community-feed]');
    feed.querySelector('[data-community-empty]')?.remove();
    feed.insertAdjacentHTML('afterbegin', html);
    feed.hidden = false;
    const post = feed.firstElementChild;
    post.tabIndex = -1;
    post.focus({ preventScroll: true });
    post.scrollIntoView({ block: 'start' });
}

function setReply(form, reply) {
    const previousReply = replies.get(form);
    const field = form.querySelector('textarea');
    if (previousReply?.prefix && field.value.startsWith(previousReply.prefix)) {
        field.value = field.value.slice(previousReply.prefix.length);
    }

    if (reply) replies.set(form, reply);
    else replies.delete(form);

    const context = form.querySelector('[data-reply-context]');
    context.hidden = !reply;
    context.querySelector('[data-reply-label]').textContent = reply ? `Replying to ${reply.author}` : '';
    if (reply) {
        const prefix = `@${reply.author}: `;
        replies.set(form, { ...reply, prefix });
        field.value = prefix + field.value;
        field.setSelectionRange(field.value.length, field.value.length);
    }
    field.placeholder = reply ? 'Write a reply…' : 'Write a comment…';
    form.querySelector('label').textContent = field.placeholder;
    form.querySelector('[type="submit"]').setAttribute('aria-label', reply ? 'Send reply' : 'Send comment');
}

document.addEventListener('click', async event => {
    const copy = event.target.closest('[data-copy-post]');
    if (copy) {
        const panel = copy.closest('.community-share');
        const status = panel.querySelector('[role="status"]');
        const link = panel.querySelector('[data-share-link]');
        try {
            await navigator.clipboard.writeText(link.value);
            status.textContent = 'Link copied.';
        } catch {
            link.hidden = false;
            link.focus();
            link.select();
            status.textContent = 'Link selected. Copy it to share.';
        }
        return;
    }
    const jump = event.target.closest('[data-jump-comments]');
    if (jump) {
        const list = jump.closest('.community-comments').querySelector('.community-comments__list');
        list.focus({ preventScroll: true });
        list.scrollIntoView({ block: 'start' });
        return;
    }
    const control = event.target.closest('[data-comment-reply], [data-cancel-reply]');
    const toggle = event.target.closest('[data-toggle-comment-replies]');
    if (toggle) {
        const repliesList = document.getElementById(toggle.getAttribute('aria-controls'));
        const expanded = toggle.getAttribute('aria-expanded') === 'true';
        repliesList.hidden = expanded;
        toggle.setAttribute('aria-expanded', String(!expanded));
        const count = Number(toggle.dataset.replyCount);
        toggle.textContent = expanded ? `Show ${count} ${count === 1 ? 'reply' : 'replies'}` : 'Hide replies';
        return;
    }
    if (!control) return;
    const form = control.closest('.community-comments').querySelector('[data-community-comment]');
    if (form.querySelector('[type="submit"]').disabled) return;

    setReply(form, control.dataset.commentReply ? {
        url: control.dataset.commentReply,
        author: control.dataset.replyAuthor,
        thread: control.dataset.replyThread,
    } : null);
    form.querySelector('textarea').focus();
});

document.addEventListener('submit', async event => {
    const form = event.target;
    if (!form.matches('[data-community-comment], [data-community-reaction], [data-community-share-form]')) return;
    event.preventDefault();

    const button = form.querySelector('button[type="submit"]');
    if (button.disabled) return;
    const error = form.querySelector('[role="alert"]');
    const data = new FormData(form);
    const reply = replies.get(form);
    button.disabled = true;
    error.hidden = true;

    try {
        const response = await fetch(reply?.url ?? form.action, {
            method: 'POST',
            headers: { Accept: 'application/json' },
            body: data,
        });
        const result = await response.json();
        if (!response.ok) {
            throw new Error(result.errors?.content?.[0] || result.message || 'Please try again.');
        }

        if (form.matches('[data-community-share-form]')) {
            form.reset();
            form.closest('.community-share').hidePopover();
            form.closest('.community-comments')?.hidePopover();
            prependCommunityPost(result.html);
            return;
        }

        if (form.matches('[data-community-reaction]')) {
            const helpful = button.querySelector('[data-post-helpful]');
            if (helpful) {
                const comment = form.closest('.community-comments__comment');
                if (comment) {
                    helpful.textContent = result.helpful;
                } else {
                    form.closest('.community-post').querySelectorAll('[data-post-helpful]').forEach(count => {
                    count.textContent = result.helpful;
                    });
                }
            } else {
                button.querySelector('span').textContent = result.helpful;
            }
            return;
        }

        const thread = document.getElementById(reply?.thread ?? form.getAttribute('aria-controls'));
        thread.querySelector('[data-empty-comments]')?.remove();
        thread.insertAdjacentHTML('beforeend', result.html);
        const rootComment = thread.closest('.community-comments__comment--root');
        if (rootComment) {
            const toggle = rootComment.querySelector('[data-toggle-comment-replies]');
            const repliesList = rootComment.querySelector('.community-comments__replies');
            const count = Number(toggle.dataset.replyCount) + 1;
            toggle.dataset.replyCount = String(count);
            toggle.disabled = false;
            const expanded = toggle.getAttribute('aria-expanded') === 'true';
            toggle.textContent = expanded ? 'Hide replies' : `Show ${count} ${count === 1 ? 'reply' : 'replies'}`;
            if (thread === repliesList) {
                toggle.setAttribute('aria-expanded', 'true');
                repliesList.hidden = false;
            }
        }
        form.closest('.community-post').querySelectorAll('[data-comment-count]').forEach(count => {
            count.textContent = Number(count.textContent) + 1;
        });
        form.reset();
        setReply(form, null);
        thread.lastElementChild.focus({ preventScroll: true });
        thread.lastElementChild.scrollIntoView({ block: 'nearest' });
    } catch (failure) {
        error.textContent = failure instanceof SyntaxError ? 'Could not complete this action. Please try again.' : failure.message;
        error.hidden = false;
    } finally {
        button.disabled = false;
    }
});
