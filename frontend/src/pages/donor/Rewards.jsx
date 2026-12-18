import { useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import Loading from "../../components/Loading";
import { useLanguage } from "../../i18n/useLanguage";

const BADGE_ICONS = {
  FIRST_DROP: "💧", LIFE_SAVER: "❤️", HERO_5: "⭐", HERO_10: "🌟", HERO_20: "🏆", EMERGENCY_RESPONDER: "🚑",
  REGULAR_DONOR: "📅", PLATELET_DONOR: "🧪", WORLD_DONOR_DAY: "🌍", AMBASSADOR: "🤝", RARE_BLOOD: "💎",
};

/** The donor's points, level progress, badges (earned and still to earn) and reward history. */
export default function Rewards() {
  const { t } = useLanguage();
  const [data, setData] = useState(null);
  const [error, setError] = useState("");

  useEffect(() => {
    api.get("/donor/rewards").then((res) => setData(res.data)).catch((err) => setError(errorMessage(err) ?? t("error.connection")));
  }, []); // eslint-disable-line react-hooks/exhaustive-deps

  if (error) return <p className="error">{error}</p>;
  if (!data) return <Loading />;

  const next = data.next_level;
  const progress = next ? Math.round((data.points / next.at) * 100) : 100;
  const earned = data.badges.filter((b) => b.earned_at);

  return (
    <>
      <section className="card">
        <h3>{t("rewards.points", { points: data.points })}</h3>
        <p>{t("rewards.level", { level: t(`level.${data.level}`) })}</p>
        <div className="progress"><span style={{ width: `${progress}%` }} /></div>
        <p className="hint">{next ? t("rewards.toNext", { n: next.at - data.points, level: t(`level.${next.level}`) }) : t("rewards.top")}</p>
        <p className="hint">{t("rewards.howTo")}</p>
      </section>

      <section className="card">
        <h3>{t("rewards.badges", { n: earned.length, total: data.badges.length })}</h3>
        <div className="badges">
          {data.badges.map((b) => (
            <div key={b.code} className={b.earned_at ? "badge-card earned" : "badge-card"}>
              <span className="badge-icon" aria-hidden="true">{BADGE_ICONS[b.code] ?? "🏅"}</span>
              <strong>{b.name}</strong>
              <span className="hint">{b.criteria}</span>
              {b.earned_at && <span className="success" dir="ltr">{b.earned_at}</span>}
            </div>
          ))}
        </div>
      </section>

      <section className="card">
        <h3>{t("rewards.history")}</h3>
        {data.history.length === 0 ? <p className="hint">{t("rewards.noHistory")}</p> : (
          <table className="table">
            <thead><tr><th>{t("donor.date")}</th><th>{t("rewards.reason")}</th><th>{t("rewards.pointsCol")}</th></tr></thead>
            <tbody>
              {data.history.map((h, i) => (
                <tr key={i}>
                  <td dir="ltr">{h.date}</td>
                  <td>{h.reason}{h.multiplier > 1 && <span className="hint"> (×{h.multiplier})</span>}</td>
                  <td dir="ltr">+{h.points}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </section>
    </>
  );
}
