'use strict';

const badge = document.querySelector('[data-new-orders]');
if (badge) {
    setInterval(async () => {
        if (document.hidden) return;
        try {
            const response = await fetch('/admin/updates/', {redirect: 'error'});
            if (response.ok) {
                const {new: count} = await response.json();
                if (badge.textContent !== String(count)) badge.textContent = String(count);
            }
        } catch {
            // The order list remains available when the polling request fails.
        }
    }, 30000);
}
