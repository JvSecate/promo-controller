/* Badge videos. Apple browsers ignore WebM transparency, so they get their own file. */
(() => {
  const apple = navigator.vendor === 'Apple Computer, Inc.';

  document.querySelectorAll('video[data-promoctl-webm]').forEach((video) => {
    const source = apple ? video.dataset.promoctlApple : video.dataset.promoctlWebm;
    if (!source) return;

    // Hide the fallback only once the video really plays.
    video.addEventListener('playing', () => {
      Array.from(video.parentElement.children).forEach((child) => {
        child.hidden = child !== video;
      });
    }, { once: true });

    video.muted = true;
    video.src = source;
    video.hidden = false;
    video.style.opacity = '0';
    video.addEventListener('playing', () => { video.style.opacity = ''; }, { once: true });
    video.play().catch(() => { video.hidden = true; });
  });
})();
