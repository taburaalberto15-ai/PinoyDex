// PinoyDex: live display ng Manage Snakes (nagbabasa lang, walang binabago sa database)
document.addEventListener('DOMContentLoaded', function () {
    const tbody = document.querySelector('table tbody');
    if (!tbody) return;

    let last = tbody.innerHTML;
    let busy = false;

    const timer = setInterval(async function () {
        // Huwag mag-refresh kung nakatago ang tab o may ginagamit sa loob ng table
        if (busy || document.hidden || tbody.contains(document.activeElement)) return;
        busy = true;

        try {
            const response = await fetch(location.href, { cache: 'no-store' });

            // Na-redirect sa login: tapos na ang session
            if (response.redirected) {
                clearInterval(timer);
                return;
            }
            if (!response.ok) return;

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const fresh = page.querySelector('table tbody');

            if (fresh && fresh.innerHTML !== last) {
                last = fresh.innerHTML;
                tbody.innerHTML = last;
                tbody.animate([{ opacity: 0.3 }, { opacity: 1 }], 600);

                // Ibalik ang filter kung may live search ang page
                document.querySelectorAll('input[type="search"], input[type="text"]').forEach(function (input) {
                    if (input.value) {
                        input.dispatchEvent(new Event('input', { bubbles: true }));
                        input.dispatchEvent(new Event('keyup', { bubbles: true }));
                    }
                });
            }
        } catch (error) {
            console.warn('Live refresh failed:', error);
        } finally {
            busy = false;
        }
    }, 5000);
});