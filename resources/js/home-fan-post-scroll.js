const loader = document.querySelector('[data-fan-post-loader]');
const grid = document.querySelector('.fan-posts:has(#home-fan-posts-title) .fan-post-grid');
const more = document.querySelector('[data-fan-post-more]');

if (loader && grid && more && typeof IntersectionObserver === 'function') {
    const moreLink = more.querySelector('a');
    const spinner = loader.firstElementChild;
    let loading = false;
    const observer = new IntersectionObserver(async (entries) => {
        if (!entries[0].isIntersecting || loading) return;
        loading = true;
        loader.classList.add('is-loading');
        try {
            const url = new URL(window.location.href);
            url.searchParams.set('fan_posts_page', loader.dataset.nextPage);
            url.searchParams.set('fan_posts_window', loader.dataset.window);
            url.searchParams.set('sort', loader.dataset.sort);
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Failed to load fan posts');
            const result = await response.json();
            grid.insertAdjacentHTML('beforeend', result.html);
            if (result.next === null) {
                observer.disconnect();
                loader.remove();
                if (result.moreUrl) {
                    moreLink.href = result.moreUrl;
                    more.hidden = false;
                } else {
                    more.remove();
                }
                return;
            }

            moreLink.href = result.moreUrl;
            loader.dataset.nextPage = result.next;
            loader.dataset.window = result.window;
            observer.unobserve(loader);
            observer.observe(loader);
        } catch {
            observer.disconnect();
            loader.textContent = 'Could not load more posts. Tap to retry.';
            loader.addEventListener('click', () => {
                loader.replaceChildren(spinner);
                observer.observe(loader);
            }, { once: true });
        } finally {
            loading = false;
            loader.classList.remove('is-loading');
        }
    }, { rootMargin: '200px' });
    more.hidden = true;
    loader.hidden = false;
    observer.observe(loader);
}
