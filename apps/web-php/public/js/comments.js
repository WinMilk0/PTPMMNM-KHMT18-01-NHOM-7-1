(() => {
    const app = document.getElementById('stream-app');
    const list = document.getElementById('comment-list');

    if (!app || !list) return;

    let afterId = Number(app.dataset.afterId || 0);
    let moderationCursor = Number(app.dataset.moderationCursor || 0);
    let polling = false;
    let pendingKey = null;
    let pendingBody = null;
    const csrf = document.querySelector('meta[name="csrf-token"]').content;

    function findComment(id) {
        return [...list.querySelectorAll('[data-comment-id]')]
            .find((element) => Number(element.dataset.commentId) === Number(id));
    }

    function renderComment(comment) {
        if (comment.status === 'hidden') {
            findComment(comment.id)?.remove();
            return;
        }

        let element = findComment(comment.id);
        if (!element) {
            element = document.createElement('article');
            element.className = 'comment';
            element.dataset.commentId = String(comment.id);
            list.append(element);
        }

        element.classList.toggle('pending-comment', comment.status === 'pending_review');
        element.replaceChildren();

        const author = document.createElement('strong');
        const body = document.createElement('p');
        author.textContent = comment.status === 'pending_review'
            ? 'Bình luận của bạn'
            : (comment.author || 'Bạn');
        body.textContent = comment.status === 'pending_review'
            ? 'Đang chờ kiểm duyệt'
            : comment.body;
        element.append(author, body);

        if (comment.created_at) {
            const time = document.createElement('time');
            time.dateTime = comment.created_at;
            time.textContent = new Date(comment.created_at).toLocaleTimeString('vi-VN', {
                hour: '2-digit',
                minute: '2-digit',
            });
            element.append(time);
        }
    }

    async function poll() {
        if (polling) return;
        polling = true;

        try {
            const url = new URL(app.dataset.pollUrl, window.location.origin);
            url.searchParams.set('after_id', String(afterId));
            url.searchParams.set('after_moderation_log_id', String(moderationCursor));
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok) throw new Error('Không thể tải bình luận mới.');

            const data = await response.json();
            data.comments.forEach(renderComment);
            data.comment_updates.forEach(renderComment);
            data.removed_ids.forEach((id) => findComment(id)?.remove());
            data.own_statuses.forEach(renderComment);
            afterId = Math.max(afterId, Number(data.next_after_id || afterId));
            moderationCursor = Math.max(
                moderationCursor,
                Number(data.next_moderation_log_id || moderationCursor),
            );
            app.dataset.afterId = String(afterId);
            app.dataset.moderationCursor = String(moderationCursor);
        } catch (error) {
            const feedback = document.getElementById('comment-feedback');
            if (feedback) feedback.textContent = error.message;
        } finally {
            polling = false;
        }
    }

    document.getElementById('comment-form')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        const input = form.elements.body;
        const button = form.querySelector('button[type="submit"]');
        const feedback = document.getElementById('comment-feedback');
        const body = input.value;

        if (!body.trim()) {
            input.setCustomValidity('Bình luận không được để trống.');
            input.reportValidity();
            return;
        }
        input.setCustomValidity('');
        button.disabled = true;
        feedback.textContent = 'Đang gửi...';
        if (pendingBody !== body) {
            pendingBody = body;
            pendingKey = crypto.randomUUID();
        }

        try {
            const response = await fetch(app.dataset.storeUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'Idempotency-Key': pendingKey,
                },
                body: JSON.stringify({ body }),
            });
            const data = await response.json();
            if (!response.ok) {
                const message = data.errors?.body?.[0] || data.message || 'Không thể gửi bình luận.';
                throw new Error(message);
            }

            renderComment(data.comment);
            input.value = '';
            pendingKey = null;
            pendingBody = null;
            feedback.textContent = data.comment.status === 'pending_review'
                ? 'Bình luận đang chờ kiểm duyệt.'
                : 'Bình luận đã được đăng.';
        } catch (error) {
            feedback.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    });

    window.setInterval(poll, 4000);
})();
