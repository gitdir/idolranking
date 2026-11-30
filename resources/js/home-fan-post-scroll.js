const loader = document.querySelector('[data-fan-post-loader]');
const grid = document.querySelector('.fan-posts:has(#home-fan-posts-title) .fan-post-grid');

if (loader && grid) {
    let loading = false;
    const observer = new IntersectionObserver(async (entries) => {
        if (!entries[0].isIntersecting || loading) return;
        loading = true;
        loader.classList.add('is-loading');
        try {
            const url = new URL(window.location.href);
            url.searchParams.set('fan_posts_page', loader.dataset.nextPage);
            url.searchParams.set('sort', loader.dataset.sort);
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Failed to load fan posts');
            const result = await response.json();
            grid.insertAdjacentHTML('beforeend', result.html);
            if (result.next) loader.dataset.nextPage = result.next;
            else {
                observer.disconnect();
                loader.remove();
            }
        } catch {
            observer.disconnect();
            loader.textContent = 'Could not load more posts. Tap to retry.';
            loader.addEventListener('click', () => {
                loader.textContent = '';
                const spinner = document.createElement('span');
                spinner.className = 'home-fan-post-spinner';
                spinner.setAttribute('role', 'status');
                spinner.setAttribute('aria-label', 'Loading');
                loader.appendChild(spinner);
                loading = false;
                observer.observe(loader);
            }, { once: true });
        } finally {
            loading = false;
            loader.classList.remove('is-loading');
        }
    }, { rootMargin: '200px' });
    observer.observe(loader);
}
