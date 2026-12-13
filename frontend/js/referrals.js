document.addEventListener('DOMContentLoaded', () => {
    const status = document.getElementById('copy-status');

    document.querySelectorAll('[data-copy-target]').forEach((button) => {
        button.addEventListener('click', async () => {
            const target = document.getElementById(button.dataset.copyTarget);
            if (!target || !status) {
                return;
            }

            const value = target instanceof HTMLInputElement
                ? target.value
                : target.textContent.trim();

            try {
                await navigator.clipboard.writeText(value);
                status.textContent = 'Copied to clipboard.';
            } catch {
                if (target instanceof HTMLInputElement) {
                    target.select();
                    document.execCommand('copy');
                    status.textContent = 'Copied to clipboard.';
                } else {
                    status.textContent = 'Select the code and copy it manually.';
                }
            }
        });
    });
});
