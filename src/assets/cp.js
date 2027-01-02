import { ev, initTelemetry } from './telemetry.js';

// Counts are sent only when "Share anonymous usage counts" is on in the settings.
const root = document.querySelector('[data-bd-metrics="1"]');
if (root) {
    initTelemetry('craft-protecteddl', '1.0.1');
    ev('open');
    if (document.querySelector('.notification.success, #notifications .success')) ev('add_ok');
}
for (const button of document.querySelectorAll('[data-bd-copy]')) {
    button.addEventListener('click', async () => {
        await navigator.clipboard.writeText(button.dataset.bdCopy);
        window.Craft?.cp?.displayNotice(button.dataset.done);
    });
}
