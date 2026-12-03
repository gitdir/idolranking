const sentinel = document.querySelector('[data-ranking-scroll]');
const grid = document.querySelector('[data-ranking-rows]');

if (sentinel && grid && typeof IntersectionObserver === 'function') {
    const indicator = sentinel.querySelector('[data-ranking-loader]');
    const retry = sentinel.querySelector('[data-ranking-retry]');
    const pagination = sentinel.querySelector('[data-ranking-pagination]');
    const loadedIds = new Set(Array.from(grid.children, (row) => row.dataset.rankingId));
    const completedUrls = new Set();
    let nextUrl = new URL(sentinel.dataset.nextUrl, window.location.href).href;
    let loading = false;

    async function loadNextPage() {
        if (loading || !nextUrl) return;

        loading = true;
        observer.unobserve(sentinel);
        retry.hidden = true;
        pagination.hidden = true;
        indicator.hidden = false;
        grid.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(nextUrl, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Ranking request failed');
            const result = await response.json();
            if (typeof result.html !== 'string' || (result.nextUrl !== null && typeof result.nextUrl !== 'string')) {
                throw new Error('Invalid ranking response');
            }

            const followingUrl = result.nextUrl === null ? null : new URL(result.nextUrl, nextUrl);
            if (followingUrl && (followingUrl.origin !== window.location.origin || followingUrl.href === nextUrl || completedUrls.has(followingUrl.href))) {
                throw new Error('Invalid next ranking page');
            }

            const template = document.createElement('template');
            template.innerHTML = result.html;
            const leader = document.querySelector('.ranking-featured [data-heart-vote-open]');
            const leaderTotal = Number(leader?.dataset.voteTotal ?? grid.dataset.leaderHearts);
            for (const row of Array.from(template.content.children)) {
                const id = row.dataset.rankingId;
                if (!id || loadedIds.has(id)) {
                    row.remove();
                    continue;
                }

                const progress = row.querySelector('.idol-ranking-progress');
                const vote = row.querySelector('[data-heart-vote-open]');
                if (progress && vote) {
                    progress.value = leaderTotal > 0 ? Math.min(1, Number(vote.dataset.voteTotal) / leaderTotal) : 0;
                }
                loadedIds.add(id);
            }
            grid.append(template.content);
            completedUrls.add(nextUrl);
            nextUrl = followingUrl?.href ?? null;
            if (nextUrl) {
                observer.observe(sentinel);
            } else {
                observer.disconnect();
            }
        } catch {
            retry.hidden = false;
            pagination.hidden = false;
        } finally {
            loading = false;
            indicator.hidden = true;
            grid.removeAttribute('aria-busy');
        }
    }

    const observer = new IntersectionObserver((entries) => {
        if (entries.some((entry) => entry.isIntersecting)) loadNextPage();
    }, { rootMargin: '200px' });

    retry.querySelector('button').addEventListener('click', loadNextPage);
    pagination.hidden = true;
    observer.observe(sentinel);
}
