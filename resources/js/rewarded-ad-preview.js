const trigger = document.querySelector('[data-watch-ad-open]');
const alertDialog = document.querySelector('#watch-ad-alert');

if (trigger && alertDialog) {
    let attempt = null;
    let script = document.querySelector('script[src="https://securepubads.g.doubleclick.net/tag/js/gpt.js"]');
    const originalLabel = trigger.textContent;
    const alertMessage = alertDialog.querySelector('[data-watch-ad-alert-message]');
    const post = async (url, token) => {
        const response = await fetch(url, { method: 'POST', headers: {
            Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': trigger.dataset.csrf,
        }, body: JSON.stringify(token ? { token } : {}) });
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || trigger.dataset.error);
        return result;
    };
    const showAlert = (message) => {
        alertMessage.textContent = message;
        if (!alertDialog.open) alertDialog.showModal();
    };

    const log = (event, details = {}) => {
        console.info('[Rewarded ad test]', event, { adUnit: trigger.dataset.adUnit, ...details });
    };
    const notify = (outcome) => {
        const message = trigger.dataset[outcome];
        showAlert(message);
    };
    const finish = (current, outcome) => {
        if (attempt !== current) return;
        attempt = null;
        clearTimeout(current.timeout);
        for (const [name, listener] of Object.entries(current.events)) {
            current.service?.removeEventListener(name, listener);
        }
        try {
            if (current.slot) window.googletag?.destroySlots([current.slot]);
        } catch {
            log('slot_cleanup_failure');
        }
        trigger.disabled = false;
        trigger.textContent = originalLabel;
        if (current.token && (!current.granted || trigger.dataset.payoutsEnabled !== 'true')) {
            post(trigger.dataset.releaseUrl, current.token).catch(() => {});
        }
        if (outcome) {
            log(outcome);
            notify(outcome);
        }
    };

    // 버튼 클릭 자체가 사전 안내에 대한 명시적 선택이다. 브라우저 이벤트는 지급 근거로 사용하지 않는다.
    trigger.addEventListener('click', async () => {
        if (attempt || trigger.disabled || alertDialog.open) return;
        if (trigger.dataset.signedIn !== 'true') {
            showAlert(trigger.dataset.loginRequired);
            return;
        }
        const current = attempt = { events: {}, visible: false, granted: false };
        trigger.disabled = true;
        trigger.textContent = trigger.dataset.loading;
        log('request');

        try {
            current.token = (await post(trigger.dataset.startUrl)).token;
        } catch (error) {
            finish(current);
            showAlert(error.message || trigger.dataset.error);
            return;
        }
        if (attempt !== current) return;

        const gpt = window.googletag ??= { cmd: [] };
        current.timeout = setTimeout(() => {
            log('timeout');
            if (!gpt.apiReady && script) {
                script.remove();
                script = null;
            }
            finish(current, 'error');
        }, 15000);

        gpt.cmd.push(() => {
            if (attempt !== current) return;
            try {
                current.slot = gpt.defineOutOfPageSlot(trigger.dataset.adUnit, gpt.enums.OutOfPageFormat.REWARDED);
                if (!current.slot) return finish(current, 'unsupported');

                const service = current.service = gpt.pubads();
                current.slot.addService(service);
                current.events = {
                    rewardedSlotReady(event) {
                        if (event.slot !== current.slot || current.visible) return;
                        log('ready');
                        clearTimeout(current.timeout);
                        try {
                            if (!event.makeRewardedVisible()) return finish(current, 'unavailable');
                            current.visible = true;
                            log('displayed');
                        } catch {
                            finish(current, 'error');
                        }
                    },
                    rewardedSlotGranted(event) {
                        if (event.slot !== current.slot || !current.visible) return;
                        current.granted = true;
                        log('granted', { amount: event.payload?.amount, type: event.payload?.type });
                        if (trigger.dataset.payoutsEnabled === 'true') {
                            post(trigger.dataset.rewardUrl, current.token).then((result) => {
                                document.querySelectorAll('[data-get-hearts-balance]').forEach((element) => {
                                    element.textContent = Number(result.heart_balance).toLocaleString();
                                });
                                if (document.body.dataset.activityMemberIsAuthenticated === 'true') {
                                    document.querySelectorAll('[data-member-heart-balance]').forEach((element) => {
                                        element.textContent = Number(result.heart_balance).toLocaleString();
                                    });
                                }
                                const today = document.querySelector('[data-get-hearts-today-earned]');
                                if (today) today.textContent = `+${Number(result.today_earned).toLocaleString()}`;
                                const progress = trigger.closest('.get-hearts-activity')?.querySelector('.get-hearts-progress');
                                if (progress && result.limit > 0) {
                                    progress.querySelector('strong').textContent = `${result.progress.toLocaleString()} / ${result.limit.toLocaleString()}`;
                                    progress.querySelector('i').style.width = `${Math.min(100, result.progress / result.limit * 100)}%`;
                                }
                                current.rewardMessage = result.message;
                                if (current.closed) showAlert(current.rewardMessage);
                            }).catch((error) => {
                                current.rewardMessage = error.message || trigger.dataset.error;
                                if (current.closed) showAlert(current.rewardMessage);
                            });
                        }
                    },
                    rewardedSlotClosed(event) {
                        if (event.slot !== current.slot) return;
                        log('closed', { granted: current.granted });
                        current.closed = true;
                        if (current.rewardMessage) showAlert(current.rewardMessage);
                        finish(current, current.granted && trigger.dataset.payoutsEnabled === 'true' ? null : (current.granted ? 'completed' : 'closed'));
                    },
                    slotRenderEnded(event) {
                        if (event.slot !== current.slot) return;
                        log('slotRenderEnded', { isEmpty: event.isEmpty });
                        if (event.isEmpty) finish(current, 'unavailable');
                    },
                };
                for (const [name, listener] of Object.entries(current.events)) service.addEventListener(name, listener);
                gpt.enableServices();
                gpt.display(current.slot);
            } catch {
                finish(current, 'error');
            }
        });

        if (!gpt.apiReady && !script) {
            const loader = script = document.createElement('script');
            loader.src = 'https://securepubads.g.doubleclick.net/tag/js/gpt.js';
            loader.async = true;
            loader.crossOrigin = 'anonymous';
            loader.addEventListener('error', () => {
                if (script !== loader) return;
                log('script_failure');
                loader.remove();
                script = null;
                finish(current, 'error');
            }, { once: true });
            document.head.appendChild(loader);
        }
    });
}
