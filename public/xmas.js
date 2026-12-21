/* SabiCart festive season — snow canvas + jingle bell sounds.
   Respects prefers-reduced-motion and never autoplays audio without
   a user gesture. All sounds are synthesized with the Web Audio API
   (no external audio files to load or break). */
(function () {
  'use strict';

  // ---------- Respect reduced motion ----------
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // ---------- Snow canvas ----------
  var canvas = document.querySelector('.xmas-snow');
  if (!reduceMotion && canvas) {
    var ctx = canvas.getContext('2d');
    var flakes = [];
    var width = 0;
    var height = 0;
    var dpr = Math.min(window.devicePixelRatio || 1, 2);

    var COUNT = Math.min(110, Math.max(50, Math.floor(window.innerWidth / 12)));

    function resize() {
      width = window.innerWidth;
      height = window.innerHeight;
      canvas.width = Math.floor(width * dpr);
      canvas.height = Math.floor(height * dpr);
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }

    function spawn(anywhere) {
      return {
        x: Math.random() * width,
        y: anywhere ? Math.random() * height : -12,
        r: 0.8 + Math.random() * 2.6,
        speed: 0.35 + Math.random() * 1.15,
        drift: 0.3 + Math.random() * 0.9,
        phase: Math.random() * Math.PI * 2,
        sway: 0.4 + Math.random() * 0.8,
        alpha: 0.35 + Math.random() * 0.55,
      };
    }

    function tick() {
      ctx.clearRect(0, 0, width, height);
      ctx.fillStyle = '#ffffff';
      for (var i = 0; i < flakes.length; i++) {
        var f = flakes[i];
        f.phase += 0.008 * f.sway;
        f.y += f.speed;
        f.x += Math.sin(f.phase) * f.drift * 0.4;
        if (f.y > height + 12 || f.x < -20 || f.x > width + 20) {
          flakes[i] = spawn(false);
          flakes[i].y = Math.min(f.y, height + 12);
          continue;
        }
        ctx.globalAlpha = f.alpha;
        ctx.beginPath();
        ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
        ctx.fill();
      }
      ctx.globalAlpha = 1;
      requestAnimationFrame(tick);
    }

    resize();
    for (var j = 0; j < COUNT; j++) flakes.push(spawn(true));
    window.addEventListener('resize', resize);
    requestAnimationFrame(tick);
  }

  // ---------- Jingle bell synthesizer ----------
  var audioCtx = null;
  var audioStarted = false;

  // Ensure AudioContext exists (with vendor prefix fallback)
  var AudioContext = window.AudioContext || window.webkitAudioContext;

  function ensureAudio() {
    if (!AudioContext || audioStarted) return;
    audioCtx = new AudioContext();
    if (audioCtx.state === 'suspended') {
      audioCtx.resume();
    }
    audioStarted = true;
  }

  // Play a single bell tone
  function playTone(freq, duration, type, when, volume) {
    if (!audioCtx) return;
    when = when || audioCtx.currentTime;
    var osc = audioCtx.createOscillator();
    var gain = audioCtx.createGain();
    osc.type = type || 'sine';
    osc.frequency.setValueAtTime(freq, when);
    gain.gain.setValueAtTime(volume || 0.12, when);
    gain.gain.exponentialRampToValueAtTime(0.001, when + duration);
    osc.connect(gain);
    gain.connect(audioCtx.destination);
    osc.start(when);
    osc.stop(when + duration);
  }

  // Jingle patterns: arrays of [freq, delay, duration, type, volume]
  var jingles = [
    // Jingle 1: classic ascending arpeggio
    [
      [659, 0, 0.12, 'sine', 0.14],
      [784, 0.1, 0.12, 'sine', 0.14],
      [1047, 0.2, 0.25, 'sine', 0.18],
      [784, 0.32, 0.15, 'sine', 0.14],
      [659, 0.42, 0.25, 'sine', 0.16],
    ],
    // Jingle 2: bright higher arpeggio
    [
      [784, 0, 0.1, 'square', 0.10],
      [1047, 0.08, 0.1, 'square', 0.10],
      [1319, 0.16, 0.18, 'square', 0.14],
      [1047, 0.26, 0.12, 'square', 0.10],
      [784, 0.36, 0.22, 'square', 0.12],
    ],
    // Jingle 3: warm lower chime
    [
      [523, 0, 0.18, 'triangle', 0.13],
      [659, 0.12, 0.18, 'triangle', 0.13],
      [784, 0.24, 0.3, 'triangle', 0.17],
      [659, 0.36, 0.15, 'triangle', 0.11],
      [523, 0.48, 0.3, 'triangle', 0.15],
    ],
    // Jingle 4: quick sparkle
    [
      [1047, 0, 0.08, 'sine', 0.11],
      [1319, 0.05, 0.08, 'sine', 0.11],
      [1568, 0.1, 0.08, 'sine', 0.13],
      [1319, 0.15, 0.08, 'sine', 0.11],
      [1047, 0.2, 0.14, 'sine', 0.12],
    ],
  ];

  function playJingle() {
    if (reduceMotion || !audioStarted) return;
    ensureAudio();
    if (!audioCtx) return;
    var pattern = jingles[Math.floor(Math.random() * jingles.length)];
    var now = audioCtx.currentTime;
    for (var i = 0; i < pattern.length; i++) {
      var note = pattern[i];
      playTone(note[0], note[2], note[3], now + note[1], note[4]);
    }
  }

  // Expose globally so storefront views can trigger jingles
  window.playJingle = playJingle;

  // ---------- Audio start on first user interaction ----------
  function startAudioOnce() {
    if (audioStarted) return;
    ensureAudio();
    if (audioStarted) {
      // Play a welcome jingle once the storefront is interactive
      setTimeout(playJingle, 300);
    }
    document.removeEventListener('pointerdown', startAudioOnce);
    document.removeEventListener('keydown', startAudioOnce);
    document.removeEventListener('click', startAudioOnce);
  }

  if (AudioContext && !reduceMotion) {
    document.addEventListener('pointerdown', startAudioOnce, { once: true });
    document.addEventListener('keydown', startAudioOnce, { once: true });
    document.addEventListener('click', startAudioOnce, { once: true });
  }

  // ---------- Auto-jingle on storefront interactions ----------
  function wireJingleTriggers() {
    if (reduceMotion || !AudioContext) return;

    // Add-to-cart buttons
    document.querySelectorAll('button.sf-btn, input[type="submit"].sf-btn').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (!audioStarted) ensureAudio();
        playJingle();
      });
    });

    // Checkout button
    document.querySelectorAll('.sf-btn-wa').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (!audioStarted) ensureAudio();
        playJingle();
      });
    });
  }

  // Wire triggers after the DOM is ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', wireJingleTriggers);
  } else {
    wireJingleTriggers();
  }
})();
