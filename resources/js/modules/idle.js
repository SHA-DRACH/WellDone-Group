/**
 * Signs the person out of an open page after a period without activity.
 *
 * The server makes the decision (SignOutWhenIdle); this only keeps the page
 * honest about it. Typing, clicking or scrolling counts as working, and is
 * reported to the server at most every four minutes so somebody filling in a
 * long form is not signed out underneath it.
 */
export function initIdle() {
    const { idleMinutes, idlePing, idleLogin } = document.body.dataset;
    const limit = Number(idleMinutes) * 60_000;

    if (!limit || !idlePing) {
        return;
    }

    const pingEvery = Math.min(4 * 60_000, limit / 3);
    const warnAt = limit - Math.min(60_000, limit / 4);
    const token = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    let last = Date.now();
    let pinged = Date.now();
    let banner = null;
    let leaving = false;

    const leave = () => {
        if (!leaving) {
            leaving = true;
            window.location.assign(idleLogin);
        }
    };

    const ping = () => {
        pinged = Date.now();
        fetch(idlePing, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' },
            credentials: 'same-origin',
        }).then((response) => {
            if ([401, 403, 419].includes(response.status)) {
                leave();
            }
        }).catch(() => {});
    };

    const active = () => {
        // Past the limit the session is already gone; do not pretend otherwise.
        if (Date.now() - last >= limit) {
            leave();
            return;
        }

        last = Date.now();
        banner?.remove();
        banner = null;

        if (last - pinged >= pingEvery) {
            ping();
        }
    };

    ['pointerdown', 'keydown', 'scroll', 'touchstart'].forEach((type) => {
        window.addEventListener(type, active, { passive: true });
    });

    setInterval(() => {
        const idle = Date.now() - last;

        if (idle >= limit + 2_000) {
            leave();
        } else if (idle >= warnAt && !banner) {
            banner = document.createElement('div');
            banner.className = 'idle-warning';
            banner.setAttribute('role', 'alert');
            banner.textContent = 'You will be signed out in under a minute. Click anywhere to stay signed in.';
            document.body.appendChild(banner);
        }
    }, 5_000);
}
