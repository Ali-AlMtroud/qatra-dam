import { useEffect, useMemo, useState } from "react";
import api, { errorMessage } from "../../api";
import { BarChart } from "../../components/charts";
import Loading from "../../components/Loading";
import WasteReasons from "../../components/WasteReasons";
import { useLanguage } from "../../i18n/useLanguage";
import EmergencyTab from "../manager/EmergencyTab";
import { formatNumber } from "../../format";

/** Ministry of Health: the national dashboard, and regional or national emergency calls for a facility in need. */
export default function MinistryHome() {
  const { t } = useLanguage();
  const [tab, setTab] = useState("dashboard");

  return (
    <>
      <div className="tabs">
        {["dashboard", "emergency"].map((name) => (
          <button key={name} className={tab === name ? "active" : ""} onClick={() => setTab(name)}>{t(`ministry.tab.${name}`)}</button>
        ))}
      </div>
      {tab === "dashboard" ? <Dashboard /> : <EmergencyTab national />}
    </>
  );
}

/** National stock (available, reserved, under testing), rare blood types, waste by year and by reason, facility efficiency, bag audit. */
function Dashboard() {
  const { t } = useLanguage();
  const [overview, setOverview] = useState(null);
  const [trend, setTrend] = useState(null);
  const [error, setError] = useState("");

  useEffect(() => {
    api.get("/ministry/overview").then((res) => setOverview(res.data)).catch((err) => setError(errorMessage(err) ?? t("error.connection")));
    api.get("/ministry/waste-trend").then((res) => setTrend(res.data));
  }, []); // eslint-disable-line react-hooks/exhaustive-deps

  if (error) return <p className="error">{error}</p>;
  if (!overview) return <Loading />;

  const tiles = [
    ["donors", formatNumber(overview.donors)], ["eligible", formatNumber(overview.eligible_donors)],
    ["facilities", overview.facilities], ["donationsMonth", overview.donations_month],
    ["transfusedMonth", overview.transfused_month], ["shortages", overview.shortages],
  ];

  return (
    <>
      <div className="stat-grid cols-3">
        {tiles.map(([key, value]) => (
          <div key={key} className={`stat ${key === "shortages" && overview.shortages > 0 ? "warn" : ""}`}>
            <strong>{value}</strong><span>{t(`ministry.stat.${key}`)}</span>
          </div>
        ))}
      </div>

      <section className="card">
        <h3>{t("ministry.stockByType")}</h3>
        <BarChart bars={overview.by_type.map((r) => ({ label: r.blood_type, value: r.rbc, highlight: r.rare, title: t("ministry.typeTip", r) }))} />
        <p className="hint">{t("ministry.rareHint")}</p>
        <div className="table-scroll">
          <table className="table">
            <thead><tr><th>{t("inventory.type")}</th><th>{t("ministry.rbc")}</th><th>{t("ministry.allProducts")}</th><th>{t("ministry.reserved")}</th><th>{t("ministry.underTesting")}</th><th>{t("ministry.eligibleDonors")}</th></tr></thead>
            <tbody>
              {overview.by_type.map((r) => (
                <tr key={r.blood_type}>
                  <td><span dir="ltr">{r.blood_type}</span> {r.rare && <span className="badge red">{t("ministry.rare")}</span>}</td>
                  <td>{r.rbc}</td><td>{r.total}</td><td>{r.reserved}</td><td>{r.under_testing}</td><td>{formatNumber(r.eligible_donors)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>

      {trend && (
        <section className="card">
          <h3>{t("ministry.wasteTrend")}</h3>
          <BarChart bars={trend.map((y) => ({ label: y.year, value: y.waste_rate, title: t("ministry.yearTip", y) }))} format={(v) => `${v}%`} />
          <p className="hint">{t("ministry.wasteHint")}</p>
        </section>
      )}

      <RareStock />
      <WasteReasons reasons={overview.waste_reasons} title={t("waste.titleYear")} />
      <Facilities />
      <UnitAudit />
    </>
  );
}

const TYPES = ["A+", "A-", "B+", "B-", "AB+", "AB-", "O+", "O-"];

/** Where a blood type is in stock: the rare negative types by default, or one chosen type. */
function RareStock() {
  const { t } = useLanguage();
  const [type, setType] = useState("");
  const [loaded, setLoaded] = useState({ type: null, rows: null });
  const [all, setAll] = useState(false);

  useEffect(() => {
    let current = true;
    api.get("/ministry/rare-stock", { params: type ? { blood_type: type } : {} }).then((res) => current && setLoaded({ type, rows: res.data }));
    return () => { current = false; };
  }, [type]);

  const rows = loaded.type === type ? loaded.rows : null;
  const shown = rows && !all ? rows.slice(0, 10) : rows;
  return (
    <section className="card">
      <div className="card-top">
        <h3>{t("ministry.rareStock")}</h3>
        <label className="inline-label">{t("inventory.type")}
          <select value={type} onChange={(e) => setType(e.target.value)} dir="ltr">
            <option value="">{t("ministry.allRare")}</option>
            {TYPES.map((b) => <option key={b} value={b}>{b}</option>)}
          </select>
        </label>
      </div>
      {!rows ? <Loading /> : rows.length === 0 ? <p className="hint">{t("ministry.noStock")}</p> : (
        <div className="table-scroll">
          <table className="table">
            <thead><tr><th>{t("ministry.col.name")}</th><th>{t("inventory.type")}</th><th>{t("ministry.rbc")}</th><th>{t("product.Platelets")}</th><th>{t("product.Plasma")}</th><th>{t("ministry.allProducts")}</th><th>{t("ministry.firstExpiry")}</th></tr></thead>
            <tbody>
              {shown.map((r) => (
                <tr key={`${r.id}-${r.blood_type}`} className={r.status === "Frozen" ? "muted-row" : ""}>
                  <td>{r.facility}<span className="hint range">{r.city}</span></td>
                  <td><span dir="ltr">{r.blood_type}</span></td>
                  <td>{r.rbc}</td><td>{r.platelets}</td><td>{r.plasma}</td><td><strong>{r.total}</strong></td>
                  <td dir="ltr">{r.first_expiry}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {rows && rows.length > 10 && (
        <button className="link" onClick={() => setAll(!all)}>{all ? t("ministry.showTop") : t("ministry.showAll", { n: rows.length })}</button>
      )}
      <p className="hint">{t("ministry.rareStockHint")}</p>
    </section>
  );
}

/** Facility efficiency over the last 90 days, sortable. */
function Facilities() {
  const { t } = useLanguage();
  const [rows, setRows] = useState(null);
  const [sort, setSort] = useState({ key: "waste_rate", desc: true });

  useEffect(() => {
    api.get("/ministry/facilities").then((res) => setRows(res.data));
  }, []);

  const sorted = useMemo(() => rows && [...rows].sort((a, b) => {
    const d = typeof a[sort.key] === "string" ? a[sort.key].localeCompare(b[sort.key]) : a[sort.key] - b[sort.key];
    return sort.desc ? -d : d;
  }), [rows, sort]);

  if (!rows) return null;
  const head = (key) => (
    <th className="sortable" onClick={() => setSort({ key, desc: sort.key === key ? !sort.desc : true })}>
      {t(`ministry.col.${key}`)} {sort.key === key ? (sort.desc ? "▼" : "▲") : ""}
    </th>
  );

  return (
    <section className="card">
      <h3>{t("ministry.facilities")}</h3>
      <div className="table-scroll">
        <table className="table">
          <thead><tr>{head("name")}{head("stock")}{head("collected")}{head("transfused")}{head("wasted")}{head("waste_rate")}{head("shortages")}</tr></thead>
          <tbody>
            {sorted.map((f) => (
              <tr key={f.id} className={f.status === "Frozen" ? "muted-row" : ""}>
                <td>{f.name}<span className="hint range">{f.city} · {t(`facilityType.${f.type}`)}</span></td>
                <td>{f.stock}</td><td>{f.collected}</td><td>{f.transfused}</td><td>{f.wasted}</td>
                <td className={f.waste_rate > 10 ? "out-of-range" : ""}>{f.waste_rate}%</td>
                <td>{f.shortages > 0 ? <span className="badge red">{f.shortages}</span> : "0"}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <p className="hint">{t("ministry.facilitiesHint")}</p>
    </section>
  );
}

/** Full lifecycle of one bag by its barcode (no donor identity). */
function UnitAudit() {
  const { t } = useLanguage();
  const [code, setCode] = useState("");
  const [unit, setUnit] = useState(null);
  const [error, setError] = useState("");

  async function find(e) {
    e.preventDefault();
    setError("");
    setUnit(null);
    try {
      setUnit((await api.get(`/ministry/units/${encodeURIComponent(code.trim())}`)).data);
    } catch (err) {
      setError(err.response?.status === 404 ? t("ministry.noUnit") : errorMessage(err) ?? t("error.connection"));
    }
  }

  return (
    <section className="card">
      <h3>{t("ministry.unitAudit")}</h3>
      <form className="row inline" onSubmit={find}>
        <input value={code} onChange={(e) => setCode(e.target.value)} placeholder={t("lab.barcode")} required dir="ltr" />
        <button className="secondary">{t("accounts.searchButton")}</button>
      </form>
      {error && <p className="error">{error}</p>}
      {unit && (
        <>
          <ul className="facts">
            <li dir="ltr">{unit.barcode}</li>
            <li><span dir="ltr">{unit.blood_type}</span> {t(`product.${unit.product}`)}</li>
            <li>{t(`unitStatus.${unit.status}`)}</li>
            {unit.at && <li>{unit.at}</li>}
          </ul>
          <ol className="timeline">
            {unit.events.map((e, i) => (
              <li key={i} className={`ev-${e.event}`}>
                <strong>{t(`ministry.event.${e.event}`)}</strong>
                <span className="hint" dir="ltr">{e.time ?? ""}</span>
                {e.where && <span>{e.where}</span>}
                {e.by && <span className="hint">{t("ministry.by", { name: e.by })}</span>}
                {e.note && <span className="hint">{e.note}</span>}
              </li>
            ))}
          </ol>
        </>
      )}
    </section>
  );
}
