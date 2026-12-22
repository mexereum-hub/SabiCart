/* Seasonal effects. Sound is opt-in and motion respects system preferences. */
(function () {
    'use strict';
    var root = document.querySelector('[data-seasonal-scope]');
    if (!root) return;
    var key = 'sabicart:seasonal:' + root.dataset.seasonalScope;
    var motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
    var canvas = root.querySelector('.seasonal-snow');
    var motionButton = root.querySelector('[data-seasonal-motion]');
    var soundButton = root.querySelector('[data-seasonal-sound]');
    var prefs = { motion: true, sound: false };
    try {
        var saved = JSON.parse(localStorage.getItem(key) || '{}');
        if (typeof saved.motion === 'boolean') prefs.motion = saved.motion;
        if (typeof saved.sound === 'boolean') prefs.sound = saved.sound;
    } catch (e) {}
    function save() {
        try { localStorage.setItem(key, JSON.stringify(prefs)); } catch (e) {}
    }
    var ctx = canvas && canvas.getContext('2d');
    var flakes = [];
    var width = 0, height = 0, frame = 0, last = 0;
    function resize() {
        if (!ctx) return;
        width = window.innerWidth;
        height = window.innerHeight;
        var dpr = Math.min(window.devicePixelRatio || 1, 2);
        canvas.width = Math.round(width * dpr);
        canvas.height = Math.round(height * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        var count = Math.min(38, Math.max(16, Math.floor(width / 35)));
        flakes = [];
        for (var i = 0; i < count; i++) {
            flakes.push({
                x: Math.random() * width,
                y: Math.random() * height,
                r: 0.8 + Math.random() * 1.5,
                speed: 12 + Math.random() * 18,
                phase: Math.random() * Math.PI * 2
            });
        }
    }
    function tick(time) {
        frame = 0;
        if (!prefs.motion || motionQuery.matches || document.hidden || !ctx) return;
        if (!last) last = time;
        var dt = Math.min((time - last) / 1000, 0.05);
        if (dt >= 0.032) {
            last = time;
            ctx.clearRect(0, 0, width, height);
            ctx.fillStyle = 'rgba(255, 255, 255, 0.65)';
            ctx.shadowColor = 'rgba(67, 92, 76, 0.3)';
            ctx.shadowBlur = 2;
            flakes.forEach(function (f) {
                f.phase += dt * 1.5;
                f.x += Math.sin(f.phase) * dt * 9;
                f.y += f.speed * dt;
                if (f.y > height + 5) { f.y = -5; f.x = Math.random() * width; }
                ctx.beginPath();
                ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
                ctx.fill();
            });
        }
        frame = requestAnimationFrame(tick);
    }
    function sync() {
        var moving = prefs.motion && !motionQuery.matches;
        if (motionButton) {
            motionButton.disabled = motionQuery.matches;
            motionButton.setAttribute('aria-pressed', String(moving));
            motionButton.textContent = motionQuery.matches ? 'Motion off (device setting)' : moving ? 'Snow on' : 'Snow off';
        }
        if (soundButton) {
            soundButton.setAttribute('aria-pressed', String(prefs.sound));
            soundButton.textContent = prefs.sound ? 'Sound on' : 'Sound off';
        }
        if (frame) cancelAnimationFrame(frame);
        frame = 0;
        last = 0;
        if (ctx) {
            canvas.hidden = !moving;
            ctx.clearRect(0, 0, width, height);
            if (moving && !document.hidden) frame = requestAnimationFrame(tick);
        }
    }
    var audio;
    function chime() {
        if (!prefs.sound) return;
        var Audio = window.AudioContext || window.webkitAudioContext;
        if (!Audio) return;
        try {
            audio = audio || new Audio();
            if (audio.state === 'suspended') audio.resume().catch(function () {});
            var start = audio.currentTime;
            [659, 784, 1047].forEach(function (freq, i) {
                var osc = audio.createOscillator();
                var gain = audio.createGain();
                var at = start + i * 0.09;
                osc.type = 'sine';
                osc.frequency.value = freq;
                gain.gain.setValueAtTime(0.035, at);
                gain.gain.exponentialRampToValueAtTime(0.001, at + 0.18);
                osc.connect(gain);
                gain.connect(audio.destination);
                osc.start(at);
                osc.stop(at + 0.18);
            });
        } catch (e) {}
    }
    if (motionButton) motionButton.addEventListener('click', function () {
        prefs.motion = !prefs.motion;
        save();
        sync();
    });
    if (soundButton) soundButton.addEventListener('click', function () {
        prefs.sound = !prefs.sound;
        save();
        sync();
        if (prefs.sound) chime();
    });
    root.addEventListener('click', function (event) {
        if (event.target.closest('[data-seasonal-chime]')) chime();
    });
    window.addEventListener('resize', resize);
    document.addEventListener('visibilitychange', sync);
    if (motionQuery.addEventListener) motionQuery.addEventListener('change', sync);
    resize();
    sync();
})();
