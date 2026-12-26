import { useEffect, useMemo, useState } from "react";
import api, { errorMessage } from "../../api";
import Loading from "../../components/Loading";
import { useLanguage } from "../../i18n/useLanguage";
import { formatNumber } from "../../format";

/**
 * Institution portal: the join code to share (and renew), the members' contribution as aggregated figures only,
 * and the leaderboards: national or in the institution's city, by points or by points per member.
 */
export default function InstitutionHome() {
  const { t } = useLanguage();
  const [data, setData] = useState(null);
  const [copied, setCopied] = useState(false);
  const [scope, setScope] = useState("national");
  const [order, setOrder] = useState("points");
  const [error, setError] = useState("");

  useEffect(() => {
    api.get("/institution/overview").then((res) => setData(res.data)).catch((err) => setError(errorMessage(err) ?? t("error.connection")));
  }, []); // eslint-disable-line react-hooks/exhaustive-deps

  const board = useMemo(() => {
    if (!data) return [];
    const rows = data.leaderboard.filter((r) => scope === "national" || r.same_city);
    return [...rows].sort((a, b) => b[order] - a[order]).map((r, i) => ({ ...r, rank: i + 1 }));
  }, [data, scope, order]);

  async function copy() {
    try {
      await navigator.clipboard.writeText(data.join_code);
      setCopied(true);
      setTimeout(() => setCopied(false), 2000);
    } catch {
      // clipboard blocked: the code stays visible to copy by hand
    }
  }

  async function renew() {
    if (!confirm(t("institution.renewConfirm"))) return;
    setError("");
    try {
      const { data: res } = await api.post("/institution/join-code");
      setData({ ...data, join_code: res.join_code });
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  if (!data) return error ? <p className="error">{error}</p> : <Loading />;

  // the top 15 of the chosen board, plus the institution's own row when it is further down
  const shown = board.filter((r) => r.rank <= 15 || r.mine);

  return (
    <>
      <section className="card join-code-card">
        <h3>{data.name}</h3>
        <p className="hint">{t("institution.shareCode")}</p>
        <div className="row">
          <code className="join-code" dir="ltr">{data.join_code}</code>
          <button className="secondary" onClick={copy}>{copied ? t("institution.copied") : t("institution.copy")}</button>
          <button className="link" onClick={renew}>{t("institution.renew")}</button>
        </div>
        {error && <p className="error">{error}</p>}
      </section>

      <div className="stat-grid">
        <div className="stat"><strong>#{data.rank}</strong><span>{t("institution.rankOf", { n: data.institutions })}</span></div>
        {data.city_rank && <div className="stat"><strong>#{data.city_rank}</strong><span>{t("institution.cityRank", { city: data.city })}</span></div>}
        <div className="stat"><strong>#{data.ratio_rank}</strong><span>{t("institution.ratioRank")}</span></div>
        <div className="stat ok"><strong>{formatNumber(data.bags_donated)}</strong><span>{t("institution.bags")}</span></div>
        <div className="stat"><strong>{formatNumber(data.total_points)}</strong><span>{t("institution.points")}</span></div>
        <div className="stat"><strong>{formatNumber(data.points_per_member)}</strong><span>{t("institution.perMember", { size: formatNumber(data.member_size) })}</span></div>
        <div className="stat"><strong>{formatNumber(data.points_this_year)}</strong><span>{t("institution.thisYear")}</span></div>
        <div className="stat"><strong>{formatNumber(data.members)}</strong><span>{t("institution.members", { size: formatNumber(data.member_size) })}</span></div>
      </div>

      <section className="card">
        <h3>{t("institution.leaderboard")}</h3>
        <div className="row board-filters">
          <div className="chips">
            {["national", "city"].map((s) => (
              <button key={s} className={`chip ${scope === s ? "active" : ""}`} onClick={() => setScope(s)} disabled={s === "city" && !data.city}>
                {s === "city" ? t("institution.scope.city", { city: data.city ?? "—" }) : t("institution.scope.national")}
              </button>
            ))}
          </div>
          <div className="chips">
            {["points", "per_member"].map((o) => (
              <button key={o} className={`chip ${order === o ? "active" : ""}`} onClick={() => setOrder(o)}>{t(`institution.order.${o}`)}</button>
            ))}
          </div>
        </div>
        <div className="table-scroll">
          <table className="table">
            <thead><tr><th>#</th><th>{t("admin.name")}</th><th>{t("admin.city")}</th><th>{t("institution.points")}</th><th>{t("institution.perMemberShort")}</th></tr></thead>
            <tbody>
              {shown.map((r) => (
                <tr key={r.name} className={r.mine ? "mine-row" : ""}>
                  <td>{r.rank <= 3 ? ["🥇", "🥈", "🥉"][r.rank - 1] : r.rank}</td>
                  <td>{r.name} <span className="hint">{t(`institutionType.${r.type}`)}</span></td>
                  <td>{r.city ?? "—"}</td>
                  <td>{formatNumber(r.points)}</td>
                  <td>{formatNumber(r.per_member)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <p className="hint">{t("institution.ratioHint")}</p>
        <p className="hint">{t("institution.privacy")}</p>
      </section>
    </>
  );
}
