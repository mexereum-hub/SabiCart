/* SabiCart festive snow — vanilla canvas, no dependencies.
   Respects prefers-reduced-motion: no snow for users who ask for less motion. */
(function () {
  'use strict';

  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  var canvas = document.querySelector('.xmas-snow');
  if (!canvas) return;

  var ctx = canvas.getContext('2d');
  var flakes = [];
  var width = 0;
  var height = 0;
  var dpr = Math.min(window.devicePixelRatio || 1, 2);

  // Fewer flakes on small screens keeps low-end phones smooth.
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
  // rAF auto-pauses in hidden tabs, so no extra visibility handling needed.
  requestAnimationFrame(tick);
})();
