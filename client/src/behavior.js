function observe(signal) {
  const start = performance.now(),
    counts = {
      moves: 0,
      clicks: 0,
      scrolls: 0,
      keys: 0,
      touches: 0,
      visibility: 0,
    };
  let last,
    velocity = 0,
    speed = 0,
    squares = 0,
    acceleration = 0,
    interval = 0,
    intervalSquares = 0;
  const times = {},
    sums = {};
  const events = {
    pointermove: "moves",
    click: "clicks",
    scroll: "scrolls",
    keydown: "keys",
    touchstart: "touches",
    visibilitychange: "visibility",
  };
  for (const [type, key] of Object.entries(events))
    document.addEventListener(
      type,
      (event) => {
        const now = performance.now(),
          dt = now - (times[key] ?? now);
        if (counts[key] >= 512 || (key === "moves" && dt < 16 && last)) return;
        counts[key]++;
        times[key] = now;
        sums[key] = (sums[key] ?? 0) + dt;
        if (key === "moves") {
          if (last) {
            const v =
              Math.hypot(event.clientX - last.x, event.clientY - last.y) / dt;
            speed += v;
            squares += v * v;
            acceleration += Math.abs(v - velocity) / dt;
            velocity = v;
            interval += dt;
            intervalSquares += dt * dt;
          }
          last = { x: event.clientX, y: event.clientY };
        }
      },
      { passive: true, signal },
    );
  return () => {
    const n = Math.max(1, counts.moves - 1);
    return {
      ...counts,
      speed: speed / n,
      variance: Math.max(0, squares / n - (speed / n) ** 2),
      acceleration: acceleration / n,
      regularity: intervalSquares
        ? Math.min(1, interval / Math.sqrt(n * intervalSquares))
        : 0,
      scrollInterval: (sums.scrolls ?? 0) / Math.max(1, counts.scrolls - 1),
      keyInterval: (sums.keys ?? 0) / Math.max(1, counts.keys - 1),
      duration: performance.now() - start,
      navigation:
        performance.getEntriesByType("navigation")[0]?.domInteractive ?? 0,
      diversity: Object.values(counts).filter((v) => v > 0).length,
    };
  };
}
