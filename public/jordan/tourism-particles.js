const canvas = document.querySelector('.tourism-particles');
const context = canvas?.getContext('2d');

if (context) {
    const servicesListing = document.body.classList.contains('services-listing');
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    const random = (min, max) => min + Math.random() * (max - min);
    const wrap = (value, size) => ((value + 10 + size) % size) - 10;
    const sprites = ['113, 239, 208', '255, 178, 100'].map(color => {
        const sprite = document.createElement('canvas');
        sprite.width = sprite.height = 32;
        const pen = sprite.getContext('2d');
        const glow = pen.createRadialGradient(16, 16, 0, 16, 16, 16);
        glow.addColorStop(0, 'rgba(255, 250, 226, 1)');
        glow.addColorStop(.17, `rgba(${color}, .95)`);
        glow.addColorStop(.38, `rgba(${color}, .4)`);
        glow.addColorStop(1, `rgba(${color}, 0)`);
        pen.fillStyle = glow;
        pen.fillRect(0, 0, 32, 32);
        return sprite;
    });

    let width;
    let height;
    let particles = [];
    let previousTime = null;
    let frame = 0;

    function draw(time, elapsed) {
        context.clearRect(0, 0, width, height);
        for (const particle of particles) {
            particle.x = wrap(particle.x + (particle.drift + Math.sin(time * particle.frequency + particle.phase) * 12) * elapsed, width + 20);
            particle.y = wrap(particle.y - particle.speed * elapsed, height + 20);
            const pulse = .65 + .35 * Math.sin(time * particle.frequency + particle.phase);
            context.globalAlpha = particle.brightness * pulse;
            const half = particle.size / 2;
            context.drawImage(particle.sprite, particle.x - half, particle.y - half, particle.size, particle.size);
        }
    }

    function animate(timestamp) {
        if (servicesListing && previousTime !== null && timestamp - previousTime < 32) {
            frame = requestAnimationFrame(animate);
            return;
        }
        const elapsed = previousTime === null ? 0 : Math.min((timestamp - previousTime) / 1000, .05);
        previousTime = timestamp;
        draw(timestamp / 1000, elapsed);
        frame = requestAnimationFrame(animate);
    }

    function fitCanvas() {
        const bounds = canvas.getBoundingClientRect();
        width = bounds.width;
        height = bounds.height;
        const scale = Math.min(devicePixelRatio || 1, servicesListing ? 1.25 : 1.75);
        canvas.width = Math.round(width * scale);
        canvas.height = Math.round(height * scale);
        context.setTransform(scale, 0, 0, scale, 0, 0);

        const count = servicesListing
            ? Math.round(Math.min(230, Math.max(75, width * height / 5400)))
            : Math.round(Math.min(420, Math.max(110, width * height / 3100)));
        particles = Array.from({length: count}, () => ({
            x: random(0, width),
            y: random(0, height),
            drift: random(-18, 18),
            speed: random(18, 52),
            size: random(4.5, 13),
            phase: random(0, Math.PI * 2),
            frequency: random(1, 3.8),
            brightness: random(.55, 1),
            sprite: sprites[Math.random() < .65 ? 0 : 1],
        }));
        draw(0, 0);
    }

    function syncAnimation() {
        cancelAnimationFrame(frame);
        previousTime = null;
        if (!reducedMotion.matches && !document.hidden) frame = requestAnimationFrame(animate);
    }

    canvas.hidden = false;
    fitCanvas();
    syncAnimation();
    addEventListener('resize', fitCanvas, {passive: true});
    document.addEventListener('visibilitychange', syncAnimation);
    reducedMotion.addEventListener('change', syncAnimation);
}
