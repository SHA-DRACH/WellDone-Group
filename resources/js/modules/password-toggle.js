/**
 * Adds a show/hide "eye" button to every password field on the page —
 * sign-in, registration, password reset and change, and profile forms.
 *
 * Done here rather than in each Blade template so every password field gets
 * it, including ones added later. Fields inside a Bootstrap input group get
 * the button as a group addon; any other field is wrapped so the button can
 * sit inside its right-hand edge.
 */
export function initPasswordToggles(root = document) {
    root.querySelectorAll('input[type="password"]:not([data-password-toggle])').forEach((input) => {
        input.setAttribute('data-password-toggle', '');

        const button = document.createElement('button');
        button.type = 'button';
        button.setAttribute('aria-pressed', 'false');
        button.innerHTML = '<i class="fa-solid fa-eye" aria-hidden="true"></i>';

        const setLabel = (shown) => {
            const label = shown ? 'Hide password' : 'Show password';
            button.setAttribute('aria-label', label);
            button.title = label;
        };
        setLabel(false);

        button.addEventListener('click', () => {
            const shown = input.type === 'password';
            input.type = shown ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(shown));
            button.querySelector('i').className = `fa-solid ${shown ? 'fa-eye-slash' : 'fa-eye'}`;
            setLabel(shown);
            input.focus({ preventScroll: true });
        });

        // A shown password goes back to hidden when the form is sent, so the
        // browser never offers to remember it as plain text.
        input.form?.addEventListener('submit', () => {
            input.type = 'password';
        });

        if (input.parentElement?.classList.contains('input-group')) {
            button.className = 'btn btn-outline-secondary password-toggle-addon';
            input.after(button);
            return;
        }

        const wrapper = document.createElement('div');
        wrapper.className = 'password-field';
        input.before(wrapper);
        wrapper.append(input, button);
        button.className = 'password-toggle';
    });
}
