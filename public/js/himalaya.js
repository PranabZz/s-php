// Silky Purple Himalayan Stippled Particle Terrain
(function () {
    const canvas = document.getElementById('himalaya-canvas');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function hash2(x, y) {
        const n = Math.sin(x * 127.1 + y * 311.7) * 43758.5453123;
        return n - Math.floor(n);
    }

    function vnoise(x, y) {
        const ix = Math.floor(x), iy = Math.floor(y);
        const fx = x - ix, fy = y - iy;
        const ux = fx * fx * (3 - 2 * fx);
        const uy = fy * fy * (3 - 2 * fy);
        const a = hash2(ix, iy);
        const b = hash2(ix + 1, iy);
        const c = hash2(ix, iy + 1);
        const d = hash2(ix + 1, iy + 1);
        return a + (b - a) * ux + (c - a) * uy + (a - b - c + d) * ux * uy;
    }

    function fbm(x, y, octaves) {
        let v = 0, amp = 0.5, freq = 1.0;
        for (let i = 0; i < octaves; i++) {
            v += (vnoise(x * freq, y * freq) * 2 - 1) * amp;
            freq *= 2.03;
            amp *= 0.5;
        }
        return v;
    }

    function ridged(x, y, octaves) {
        let v = 0, amp = 0.52, freq = 1.0, weight = 1.0;
        for (let i = 0; i < octaves; i++) {
            let n = 1 - Math.abs(vnoise(x * freq, y * freq) * 2 - 1);
            n = n * n * weight;
            weight = Math.max(0.15, Math.min(1.0, n * 1.85));
            v += n * amp;
            freq *= 2.12;
            amp *= 0.49;
        }
        return v;
    }

    function himalayaSurface(u, v) {
        const wx = fbm(u * 2.5 + 1.4, v * 2.1 + 0.3, 3) * 0.06;
        const wy = fbm(u * 2.5 + 5.7, v * 2.1 + 2.9, 3) * 0.055;
        const uu = u + wx;
        const vv = v + wy;

        const env =
            0.52 * Math.exp(-Math.pow((uu - 0.11) / 0.12, 2)) +
            0.62 * Math.exp(-Math.pow((uu - 0.25) / 0.09, 2)) +
            0.38 * Math.exp(-Math.pow((uu - 0.38) / 0.10, 2)) +
            1.02 * Math.exp(-Math.pow((uu - 0.54) / 0.13, 2)) +
            0.72 * Math.exp(-Math.pow((uu - 0.67) / 0.10, 2)) +
            0.68 * Math.exp(-Math.pow((uu - 0.84) / 0.13, 2)) +
            0.45 * Math.exp(-Math.pow((uu - 0.98) / 0.11, 2));

        const r1 = ridged(uu * 4.8 + 2.3, vv * 3.0 + 0.7, 5);
        const r2 = ridged(uu * 11.0 + 7.1, vv * 6.0 + 3.9, 4);

        const backBand = Math.exp(-Math.pow((v - 0.20) / 0.23, 2));
        const midBand = Math.exp(-Math.pow((v - 0.46) / 0.20, 2));

        const hBack = (0.22 + env * 0.92) * (0.42 + 0.95 * r1) * backBand;
        const hMid = (0.20 + 0.52 * (0.5 + 0.5 * Math.sin(uu * 7.8 + 0.9))) * (0.38 + 0.90 * r1) * midBand;
        const detail = 0.17 * r2 * (1 - v * 0.60);

        return (hBack + hMid * 0.50 + detail) * (1 - Math.pow(v, 2.15) * 0.80);
    }

    let accA = null;
    let accT = null;
    let bufW = 0;
    let bufH = 0;

    function buildField() {
        const vw = window.innerWidth;
        const vh = window.innerHeight;
        const scale = Math.min(window.devicePixelRatio || 1, 1.5);
        bufW = Math.min(1800, Math.max(640, Math.floor(vw * scale)));
        bufH = Math.min(1200, Math.max(480, Math.floor(vh * scale)));

        canvas.width = bufW;
        canvas.height = bufH;

        const size = bufW * bufH;
        accA = new Float32Array(size);
        accT = new Float32Array(size);

        const rows = vw < 640 ? 115 : 165;
        const cols = vw < 640 ? 440 : 760;

        for (let r = 0; r < rows; r++) {
            const v = r / (rows - 1);
            const baseY = bufH * (0.58 + Math.pow(v, 1.48) * 0.48);
            const mistScatter = Math.pow(Math.max(0, v - 0.28), 1.85) * (bufH * 0.085);
            const yScale = bufH * 0.29 * (1 - v * 0.24);

            for (let c = 0; c < cols; c++) {
                if (v > 0.40 && hash2(c * 9.1, r * 13.7) > (1.15 - (v - 0.40) * 1.25)) continue;

                const u = (c + (hash2(c * 3.7, r * 5.1) - 0.5) * 0.95) / (cols - 1);
                const elev = himalayaSurface(u, v);

                const sx = (u - 0.5) * bufW * (1.04 + v * 0.14) + bufW * 0.5;
                const sy = baseY - elev * yScale;

                const jx = (hash2(c * 1.9, r * 2.7) - 0.5) * (1.3 + mistScatter * 0.85);
                const jy = (hash2(c * 4.3, r * 1.1) - 0.5) * (1.1 + mistScatter * 1.4);

                const px = (sx + jx) | 0;
                const py = (sy + jy) | 0;
                if (px < 0 || px >= bufW || py < 0 || py >= bufH) continue;

                const dotA = (0.12 + 0.28 * Math.min(1, elev)) * (1 - Math.pow(v, 1.75) * 0.52);
                const idx = py * bufW + px;
                accA[idx] += dotA;
                const et = Math.min(1, elev * 0.95);
                if (et > accT[idx]) accT[idx] = et;
            }
        }

        const mistCount = vw < 640 ? 22000 : 42000;
        for (let i = 0; i < mistCount; i++) {
            const u = hash2(i * 0.71, 1.3);
            const v = 0.20 + Math.pow(hash2(i * 1.37, 4.9), 0.70) * 0.80;
            const elev = himalayaSurface(u, v);
            const baseY = bufH * (0.58 + Math.pow(v, 1.48) * 0.48);
            const sy = baseY - elev * bufH * 0.22 + (hash2(i * 2.9, 8.1) - 0.15) * bufH * 0.30 * v;
            const px = (u * bufW) | 0;
            const py = sy | 0;
            if (px >= 0 && px < bufW && py >= 0 && py < bufH) {
                const idx = py * bufW + px;
                accA[idx] += 0.22 * (1 - (py / bufH) * 0.55);
                const et = elev * 0.65;
                if (et > accT[idx]) accT[idx] = et;
            }
        }

        paintField();
    }

    function paintField() {
        if (!accA || !accT) return;
        const dark = document.documentElement.classList.contains('dark');
        const img = ctx.createImageData(bufW, bufH);
        const data = img.data;
        const size = bufW * bufH;

        for (let i = 0; i < size; i++) {
            const a = accA[i];
            if (a <= 0.005) continue;

            const alpha = 1 - Math.exp(-a * 2.4);
            const t = accT[i];
            const o = i << 2;

            if (dark) {
                data[o] = (138 + 94 * t) | 0;
                data[o + 1] = (64 + 120 * t) | 0;
                data[o + 2] = (242 + 13 * t) | 0;
                data[o + 3] = (alpha * 235) | 0;
            } else {
                data[o] = (94 + 54 * t) | 0;
                data[o + 1] = (22 + 34 * t) | 0;
                data[o + 2] = (192 + 44 * t) | 0;
                data[o + 3] = (alpha * 225) | 0;
            }
        }

        ctx.putImageData(img, 0, 0);
    }

    let resizeTimer = null;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(buildField, 120);
    }, { passive: true });

    if (!reducedMotion) {
        window.addEventListener('mousemove', (e) => {
            const nx = (e.clientX / Math.max(1, window.innerWidth) - 0.5) * -14;
            const ny = (e.clientY / Math.max(1, window.innerHeight) - 0.5) * -8;
            canvas.style.transform = `translate3d(${nx.toFixed(1)}px, ${ny.toFixed(1)}px, 0) scale(1.03)`;
        }, { passive: true });
    }

    window.__redrawHimalaya = paintField;
    buildField();
})();
