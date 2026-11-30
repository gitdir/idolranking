<script>
    (() => {
        const slotSelector = 'ins[data-adsense-slot]';
        if (!document.querySelector(slotSelector)) return;

        const sidebarSlot = document.getElementById('fan-detail-sidebar-ad-slot');
        const listSlot = document.getElementById('fan-detail-list-ad-slot');
        // Match the stacked layout breakpoint for .fan-detail-columns.
        const stackedLayout = sidebarSlot && window.matchMedia('(max-width: 959px)');
        const initializeVisibleAds = () => {
            const responsiveSlot = stackedLayout?.matches ? listSlot : sidebarSlot;
            if (responsiveSlot?.isConnected) responsiveSlot.replaceWith(responsiveSlot.content);

            for (const slot of document.querySelectorAll(slotSelector)) {
                slot.removeAttribute('data-adsense-slot');
                if (!slot.hasAttribute('data-adsbygoogle-status')) {
                    (window.adsbygoogle = window.adsbygoogle || []).push({});
                }
            }
        };

        const start = () => {
            stackedLayout?.addEventListener('change', initializeVisibleAds);
            initializeVisibleAds();
        };

        const source = 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js';
        const existingLoader = document.querySelector('script[src^="' + source + '"]');
        if (existingLoader) {
            if (window.adsbygoogle?.loaded) start();
            else existingLoader.addEventListener('load', start, { once: true });
            return;
        }

        const loader = document.createElement('script');
        loader.async = true;
        loader.crossOrigin = 'anonymous';
        loader.src = source + '?client=' + document.querySelector(slotSelector).dataset.adClient;
        loader.addEventListener('load', start, { once: true });
        document.head.append(loader);
    })();
</script>
