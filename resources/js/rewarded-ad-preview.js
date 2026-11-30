const dialog = document.querySelector('#watch-ad-dialog');
const trigger = document.querySelector('[data-watch-ad-open]');

if (dialog && trigger) {
    const consent = dialog.querySelector('[data-watch-ad-consent]');
    const status = dialog.querySelector('[data-watch-ad-status]');
    let attempt;
    let script;
    const diagnose = (event, details = {}) => {
        if (dialog.hasAttribute('data-watch-ad-diagnostics')) {
            console.info('[Rewarded ad test]', event, { adUnit: dialog.dataset.adUnit, ...details });
        }
    };

    const finish = (current, outcome) => {
        if (attempt !== current) return;
        attempt = null;
        clearTimeout(current.timeout);
        for (const [name, listener] of Object.entries(current.events)) {
            current.service.removeEventListener(name, listener);
        }
        if (current.slot) window.googletag.destroySlots([current.slot]);
        consent.disabled = false;
        trigger.disabled = false;
        status.textContent = outcome ? dialog.dataset[outcome] : '';
        diagnose(outcome ?? 'Cancelled');
        if (!dialog.open) {
            trigger.focus();
            if (outcome) {
                document.dispatchEvent(new CustomEvent('idolranking:notify', { detail: {
                    type: outcome === 'completed' || outcome === 'closed' ? 'info' : 'error',
                    title: dialog.querySelector('h2').textContent,
                    message: dialog.dataset[outcome],
                }}));
            }
        }
    };

    trigger.addEventListener('click', () => {
        if (attempt || dialog.open) return;
        status.textContent = '';
        dialog.showModal();
        document.documentElement.classList.add('watch-ad-open');
    });
    dialog.querySelector('[data-watch-ad-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        document.documentElement.classList.remove('watch-ad-open');
        if (attempt?.visible) return;
        if (attempt) finish(attempt);
        else trigger.focus();
    });

    consent.addEventListener('click', () => {
        if (attempt || !dialog.open) return;
        const current = { events: {}, visible: false, granted: false };
        diagnose('Consent given; requesting GPT slot');
        attempt = current;
        consent.disabled = true;
        trigger.disabled = true;
        status.textContent = dialog.dataset.loading;

        const gpt = window.googletag ??= { cmd: [] };
        current.timeout = setTimeout(() => {
            if (!gpt.apiReady && script) {
                script.remove();
                script = null;
            }
            finish(current, 'error');
        }, 15000);

        gpt.cmd.push(() => {
            if (attempt !== current) return;
            try {
                current.slot = gpt.defineOutOfPageSlot(dialog.dataset.adUnit, gpt.enums.OutOfPageFormat.REWARDED);
                if (!current.slot) {
                    finish(current, 'unsupported');
                    return;
                }
                diagnose('REWARDED slot initialized');

                const service = current.service = gpt.pubads();
                current.slot.addService(service);
                current.events = {
                    rewardedSlotReady(event) {
                        if (event.slot !== current.slot || current.visible) return;
                        diagnose('rewardedSlotReady');
                        clearTimeout(current.timeout);
                        current.visible = true;
                        dialog.close();
                        try {
                            if (!event.makeRewardedVisible()) finish(current, 'unavailable');
                        } catch {
                            finish(current, 'error');
                        }
                    },
                    rewardedSlotGranted(event) {
                        // A GPT browser event changes preview feedback only.
                        if (event.slot === current.slot && current.visible) {
                            current.granted = true;
                            diagnose('rewardedSlotGranted', { amount: event.payload?.amount, type: event.payload?.type });
                        }
                    },
                    rewardedSlotClosed(event) {
                        if (event.slot !== current.slot) return;
                        diagnose('rewardedSlotClosed', { granted: current.granted });
                        finish(current, current.granted ? 'completed' : 'closed');
                    },
                    slotRenderEnded(event) {
                        if (event.slot !== current.slot) return;
                        diagnose('slotRenderEnded', { isEmpty: event.isEmpty });
                        if (event.isEmpty) finish(current, 'unavailable');
                    },
                };
                for (const [name, listener] of Object.entries(current.events)) {
                    service.addEventListener(name, listener);
                }
                gpt.enableServices();
                gpt.display(current.slot);
            } catch {
                finish(current, 'error');
            }
        });

        if (!gpt.apiReady && !script) {
            const loader = script = document.createElement('script');
            script.src = 'https://securepubads.g.doubleclick.net/tag/js/gpt.js';
            script.async = true;
            script.crossOrigin = 'anonymous';
            script.addEventListener('error', () => {
                if (script !== loader) return;
                loader.remove();
                script = null;
                if (attempt) finish(attempt, 'error');
            }, { once: true });
            document.head.appendChild(script);
        }
    });
}
