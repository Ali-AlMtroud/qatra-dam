import { useLanguage } from "../i18n/useLanguage";
import { formatNumber } from "../format";

const REASONS = ["expired", "screening", "transport", "defect"];

/** Lost bags by reason (expired, failed screening, damaged in transport, defective bag), as proportional bars. */
export default function WasteReasons({ reasons, title }) {
  const { t } = useLanguage();
  const total = REASONS.reduce((sum, r) => sum + (reasons[r] ?? 0), 0);

  return (
    <section className="card">
      <h3>{title}</h3>
      {total === 0 ? <p className="hint">{t("waste.none")}</p> : (
        <ul className="waste-reasons">
          {REASONS.map((r) => {
            const n = reasons[r] ?? 0;
            const pct = Math.round((n / total) * 100);
            return (
              <li key={r} className={`reason-${r}`}>
                <span className="reason-name">{t(`waste.${r}`)}</span>
                <span className="reason-bar"><span style={{ width: `${pct}%` }} /></span>
                <span className="reason-value">{formatNumber(n)} <span className="hint">({pct}%)</span></span>
              </li>
            );
          })}
        </ul>
      )}
    </section>
  );
}
