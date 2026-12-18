import { useState } from "react";

/**
 * Bar chart in inline SVG. `bars`: [{ label, value, highlight?, title? }]. Hover or tap a bar to see its value;
 * `format` turns a value into its label (e.g. a percentage).
 */
export function BarChart({ bars, format = (v) => v, height = 200 }) {
  const [hover, setHover] = useState(null);
  const W = 600, H = height, P = 26, top = 18;
  const max = Math.max(1, ...bars.map((b) => b.value));
  const slot = (W - 2 * P) / Math.max(bars.length, 1);
  const bw = Math.min(46, slot * 0.66);
  const y = (v) => H - P - (v / max) * (H - P - top);

  return (
    <svg className="chart bar-chart" viewBox={`0 0 ${W} ${H}`} role="img" dir="ltr" onMouseLeave={() => setHover(null)}>
      <line x1={P} x2={W - P} y1={H - P} y2={H - P} className="chart-axis" />
      {bars.map((b, i) => {
        const cx = P + slot * i + slot / 2;
        const showLabel = bars.length <= 12 || i % Math.ceil(bars.length / 10) === 0 || i === bars.length - 1;
        return (
          <g key={b.label + i} onMouseEnter={() => setHover(i)} onClick={() => setHover(i)}>
            <rect x={cx - slot / 2} y={0} width={slot} height={H} fill="transparent" />
            <rect x={cx - bw / 2} y={y(b.value)} width={bw} height={Math.max(0, H - P - y(b.value))} rx={4}
              className={`bar ${b.highlight ? "highlight" : ""} ${hover === i ? "active" : ""}`} style={{ animationDelay: `${i * 25}ms` }} />
            {(bars.length <= 12 || hover === i) && (
              <text x={cx} y={y(b.value) - 5} textAnchor="middle" className="chart-label strong">{format(b.value)}</text>
            )}
            {showLabel && <text x={cx} y={H - 8} textAnchor="middle" className="chart-label">{b.label}</text>}
          </g>
        );
      })}
      {hover !== null && bars[hover].title && (
        <g className="chart-tip" pointerEvents="none">
          <rect x={Math.min(Math.max(P + slot * hover + slot / 2 - 90, 0), W - 180)} y={0} width={180} height={24} rx={6} />
          <text x={Math.min(Math.max(P + slot * hover + slot / 2, 90), W - 90)} y={16} textAnchor="middle">{bars[hover].title}</text>
        </g>
      )}
    </svg>
  );
}

/** Line chart in inline SVG (no chart library): dashed lines for the accepted limits, a tooltip on hover or tap. */
export function LineChart({ dates, series, limits, unit }) {
  const [hover, setHover] = useState(null);
  const W = 600, H = 200, P = 30;
  const all = [...series.flatMap((s) => s.values), ...limits].filter((v) => v != null);
  const pad = Math.max(1, (Math.max(...all) - Math.min(...all)) * 0.1);
  const lo = Math.floor(Math.min(...all) - pad);
  const hi = Math.ceil(Math.max(...all) + pad);
  const x = (i) => (dates.length === 1 ? W / 2 : P + (i * (W - 2 * P)) / (dates.length - 1));
  const y = (v) => H - P - ((v - lo) * (H - 2 * P)) / (hi - lo);
  const tipX = hover === null ? 0 : Math.min(Math.max(x(hover), 70), W - 70);

  return (
    <svg className="chart" viewBox={`0 0 ${W} ${H}`} role="img" dir="ltr" onMouseLeave={() => setHover(null)}>
      {limits.map((l) => (
        <g key={l}>
          <line x1={P} x2={W - P} y1={y(l)} y2={y(l)} className="chart-limit" />
          <text x={W - P} y={y(l) - 5} textAnchor="end" className="chart-label">{l}</text>
        </g>
      ))}
      {hover !== null && <line x1={x(hover)} x2={x(hover)} y1={P / 2} y2={H - P} className="chart-guide" />}
      {series.map((s) => (
        <g key={s.label}>
          <polyline points={s.values.map((v, i) => `${x(i)},${y(v)}`).join(" ")} className={s.second ? "chart-line second" : "chart-line"} />
          {s.values.map((v, i) => (
            <circle key={i} cx={x(i)} cy={y(v)} r={hover === i ? 7 : 5} className={`chart-dot ${s.second ? "second" : ""} ${s.flags[i] ? "low" : ""}`} />
          ))}
        </g>
      ))}
      {dates.map((d, i) => (
        <g key={d + i}>
          {(dates.length <= 8 || i === 0 || i === dates.length - 1) && (
            <text x={x(i)} y={H - 8} textAnchor="middle" className="chart-label">{d.slice(0, 7)}</text>
          )}
          {/* wide invisible strip per visit: easy to hover with a mouse or tap on a phone */}
          <rect x={x(i) - (W - 2 * P) / Math.max(dates.length, 1) / 2} y={0} width={(W - 2 * P) / Math.max(dates.length, 1)} height={H}
            fill="transparent" onMouseEnter={() => setHover(i)} onClick={() => setHover(i)} />
        </g>
      ))}
      {hover !== null && (
        <g className="chart-tip" pointerEvents="none">
          <rect x={tipX - 66} y={2} width={132} height={40} rx={8} />
          <text x={tipX} y={18} textAnchor="middle">{dates[hover]}</text>
          <text x={tipX} y={33} textAnchor="middle" className="strong">
            {series.map((s) => s.values[hover]).join(" / ")} {unit}
          </text>
        </g>
      )}
    </svg>
  );
}
