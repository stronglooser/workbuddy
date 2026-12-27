// Zahlen zählen beim Laden kurz hoch. Ohne JavaScript oder mit
// „Bewegung reduzieren" steht sofort der richtige Wert da.
const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function countUp(element) {
    const target = Number(element.dataset.count);

    if (calm || !Number.isFinite(target) || target <= 0) {
        return;
    }

    const duration = 700;
    const start = performance.now();

    function step(now) {
        const progress = Math.min(1, (now - start) / duration);
        const eased = 1 - Math.pow(1 - progress, 3);
        element.textContent = String(Math.round(target * eased));

        if (progress < 1) {
            requestAnimationFrame(step);
        }
    }

    requestAnimationFrame(step);
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-count]').forEach(countUp);
});

// Formulare mit data-busy zeigen nach dem Absenden, dass gearbeitet wird, und
// nehmen kein zweites Absenden an. Das Formular geht ganz normal an den Server:
// Auf dem iPhone kommen Dateien nur so sicher an. Die Anzeige läuft deshalb
// ohne Prozentwert und rein über CSS, damit sie auch weiterläuft, während der
// Browser auf die Antwort wartet.
function busyForms() {
    document.querySelectorAll('form[data-busy]').forEach((form) => {
        const button = form.querySelector('button[type=submit]');
        const note = form.querySelector('.busy-note');
        const label = button ? button.textContent : '';

        form.addEventListener('submit', (event) => {
            if (form.classList.contains('is-busy')) {
                event.preventDefault();

                return;
            }

            form.classList.add('is-busy');

            if (button) {
                button.textContent = form.dataset.busy;
                button.setAttribute('aria-disabled', 'true');
            }

            if (note) {
                note.hidden = false;
                note.scrollIntoView({ block: 'nearest' });
            }
        });

        // Kommt man mit „Zurück" auf die Seite, ist das Formular wieder frei.
        window.addEventListener('pageshow', () => {
            form.classList.remove('is-busy');

            if (button) {
                button.textContent = label;
                button.removeAttribute('aria-disabled');
            }

            if (note) {
                note.hidden = true;
            }
        });
    });
}

document.addEventListener('DOMContentLoaded', busyForms);
