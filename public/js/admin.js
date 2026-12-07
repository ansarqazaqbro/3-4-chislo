document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-copy-text]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const text = btn.getAttribute('data-copy-text') || '';
            if (!text) return;

            try {
                await navigator.clipboard.writeText(text);
                const original = btn.textContent;
                btn.textContent = 'Скопировано';
                setTimeout(() => {
                    btn.textContent = original;
                }, 1500);
            } catch {
                window.prompt('Скопируйте значение:', text);
            }
        });
    });

    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const message = form.getAttribute('data-confirm') || 'Подтвердите действие.';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
});
