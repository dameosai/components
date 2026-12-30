/* ============================================================
 * Dameosai Auth - Country Dial-Code Flag Picker (198 Countries)
 * Enforces numeric-only input and strict per-country digit limits.
 * ============================================================ */
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-phone-picker]').forEach((picker) => {
        const trigger = picker.querySelector('[data-country-trigger]');
        const menu = picker.querySelector('[data-country-menu]');
        const search = picker.querySelector('[data-country-search]');
        const flagImg = picker.querySelector('[data-country-flag]');
        const dialText = picker.querySelector('[data-country-dial]');
        const isoInput = document.getElementById('signup-country-iso');
        const dialInput = document.getElementById('signup-country-code');
        const phoneInput = picker.querySelector('.auth-phone-input');
        const options = Array.from(picker.querySelectorAll('.auth-country-option'));

        if (!trigger || !menu) return;

        const getMaxDigits = () => {
            const raw = parseInt(phoneInput?.getAttribute('data-max-digits') || '12', 10);
            return Number.isFinite(raw) && raw > 0 ? raw : 12;
        };

        const sanitizePhone = () => {
            if (!phoneInput) return;
            const max = getMaxDigits();
            const digitsOnly = phoneInput.value.replace(/\D+/g, '').slice(0, max);
            if (phoneInput.value !== digitsOnly) {
                phoneInput.value = digitsOnly;
            }
        };

        // Enforce numeric-only + per-country length limit while typing or pasting
        if (phoneInput) {
            phoneInput.addEventListener('keydown', (e) => {
                const allowed = ['Backspace', 'Delete', 'Tab', 'ArrowLeft', 'ArrowRight', 'Home', 'End', 'Enter'];
                if (allowed.includes(e.key) || e.ctrlKey || e.metaKey) return;
                if (!/^\d$/.test(e.key)) {
                    e.preventDefault();
                    return;
                }
                const hasSelection = phoneInput.selectionStart !== phoneInput.selectionEnd;
                const currentDigits = phoneInput.value.replace(/\D+/g, '').length;
                if (!hasSelection && currentDigits >= getMaxDigits()) {
                    e.preventDefault();
                }
            });
            phoneInput.addEventListener('input', sanitizePhone);
            phoneInput.addEventListener('paste', () => {
                window.setTimeout(sanitizePhone, 0);
            });
        }

        const closeMenu = () => {
            menu.hidden = true;
            trigger.setAttribute('aria-expanded', 'false');
        };

        const openMenu = () => {
            menu.hidden = false;
            trigger.setAttribute('aria-expanded', 'true');
            if (search) {
                search.value = '';
                options.forEach((opt) => { opt.hidden = false; });
                setTimeout(() => search.focus(), 10);
            }
        };

        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            if (menu.hidden) openMenu();
            else closeMenu();
        });

        options.forEach((opt) => {
            opt.addEventListener('click', () => {
                const iso = (opt.dataset.iso || '').toUpperCase();
                const dial = opt.dataset.dial || '';
                const placeholder = opt.dataset.placeholder || '123 456 7890';
                const maxDigits = opt.dataset.maxDigits || '12';

                if (flagImg && iso) flagImg.src = `https://flagcdn.com/w40/${iso.toLowerCase()}.png`;
                if (dialText) dialText.textContent = dial;
                if (isoInput) isoInput.value = iso;
                if (dialInput) dialInput.value = dial;
                if (phoneInput) {
                    phoneInput.placeholder = placeholder;
                    phoneInput.setAttribute('maxlength', maxDigits);
                    phoneInput.setAttribute('data-max-digits', maxDigits);
                    sanitizePhone();
                }

                options.forEach((o) => {
                    const selected = o === opt;
                    o.classList.toggle('is-selected', selected);
                    o.setAttribute('aria-selected', String(selected));
                });
                closeMenu();
            });
        });

        if (search) {
            search.addEventListener('input', () => {
                const q = search.value.trim().toLowerCase();
                options.forEach((opt) => {
                    const name = (opt.dataset.name || '').toLowerCase();
                    const dial = (opt.dataset.dial || '').toLowerCase();
                    const iso = (opt.dataset.iso || '').toLowerCase();
                    opt.hidden = q !== '' && !name.includes(q) && !dial.includes(q) && !iso.includes(q);
                });
            });
            search.addEventListener('click', (e) => e.stopPropagation());
        }

        document.addEventListener('click', (e) => {
            if (!picker.contains(e.target)) closeMenu();
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !menu.hidden) closeMenu();
        });
    });
});
