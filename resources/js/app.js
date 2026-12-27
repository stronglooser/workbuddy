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
