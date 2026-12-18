import { useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import { BarChart } from "../../components/charts";
import Loading from "../../components/Loading";
import WasteReasons from "../../components/WasteReasons";
import { useLanguage } from "../../i18n/useLanguage";
import AuditTab from "./AuditTab";
import EmergencyTab from "./EmergencyTab";
import SettingsTab from "./SettingsTab";
import StaffTab from "./StaffTab";

const TABS = ["overview", "emergency", "settings", "staff", "audit"];

/** Blood bank manager: figures, emergency calls, thresholds and capacity, staff accounts, audit trail. */
export default function ManagerHome() {
  const { t } = useLanguage();
  const [tab, setTab] = useState(() => {
    try {
      return localStorage.getItem("qd_manager_tab") ?? "overview";
    } catch {
      return "overview";
    }
  });

  function open(name) {
    setTab(name);
    try {
      localStorage.setItem("qd_manager_tab", name);
    } catch {
      // only a convenience
    }
  }

  return (
    <>
      <div className="tabs">
        {TABS.map((name) => (
          <button key={name} className={tab === name ? "active" : ""} onClick={() => open(name)}>{t(`manager.tab.${name}`)}</button>
        ))}
      </div>
      {tab === "overview" && <Overview />}
      {tab === "emergency" && <EmergencyTab />}
      {tab === "settings" && <SettingsTab />}
      {tab === "staff" && <StaffTab />}
      {tab === "audit" && <AuditTab />}
    </>
  );
}

/** The facility at a glance: stock, today's appointments, the last 30 days. */
function Overview() {
  const { t } = useLanguage();
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [open, setOpen] = useState(null);   // the tile whose rows are shown

  useEffect(() => {
    api.get("/manager/overview").then((res) => setData(res.data)).catch((err) => setError(errorMessage(err) ?? t("error.connection")));
  }, []); // eslint-disable-line react-hooks/exhaustive-deps

  if (error) return <p className="error">{error}</p>;
  if (!data) return <Loading />;

  const tiles = [
    ["available", data.available, ""],
    ["reserved", data.reserved, ""],
    ["underTesting", data.under_testing, ""],
    ["belowThreshold", data.below_threshold, data.below_threshold > 0 ? "warn" : "ok"],
    ["expiring", data.expiring, data.expiring > 0 ? "warn" : ""],
    ["today", data.today_appointments, ""],
    ["donations30", data.donations_30d, ""],
    ["transfused30", data.transfused_30d, "ok"],
    ["wasteRate", `${data.waste_rate}%`, data.waste_rate > 10 ? "warn" : "ok"],
    ["staff", data.active_staff, ""],
  ];

  return (
    <>
      <div className="stat-grid cols-5">
        {tiles.map(([key, value, tone]) => (
          <button type="button" key={key} className={`stat clickable ${tone} ${open === key ? "selected" : ""}`}
            aria-expanded={open === key} onClick={() => setOpen(open === key ? null : key)}>
            <strong>{value}</strong>
            <span>{t(`manager.stat.${key}`)}</span>
          </button>
        ))}
      </div>
      <p className="hint">{t("manager.detailsHint")}</p>
      {open && <Details key={open} name={open} onClose={() => setOpen(null)} />}
      <WasteReasons reasons={data.waste_reasons} title={t("waste.title30")} />
      <section className="card">
        <h3>{t("manager.daily")}</h3>
        <BarChart bars={data.daily.map((d) => ({ label: d.date.slice(5), value: d.value, title: `${d.date}: ${d.value}` }))} />
      </section>
    </>
  );
}

// Columns shown for each tile: [field, header, how to show the value].
const DETAIL_COLUMNS = {
  available: [["blood_type", "type", "ltr"], ["product", "product", "product"], ["available", "available"], ["min", "min"]],
  belowThreshold: [["blood_type", "type", "ltr"], ["product", "product", "product"], ["available", "available"], ["min", "min"], ["incoming", "incoming"], ["status", "status", "level"]],
  reserved: [["barcode", "barcode", "ltr"], ["blood_type", "type", "ltr"], ["product", "product", "product"], ["expires", "expires", "ltr"]],
  underTesting: [["barcode", "barcode", "ltr"], ["blood_type", "type", "ltr"], ["product", "product", "product"], ["status", "status", "unitStatus"]],
  expiring: [["barcode", "barcode", "ltr"], ["blood_type", "type", "ltr"], ["product", "product", "product"], ["expires", "expires", "ltr"]],
  today: [["time", "time", "ltr"], ["donor", "donor"], ["blood_type", "type", "ltr"], ["type", "donation", "donationType"], ["status", "status", "status"]],
  donations30: [["time", "time", "ltr"], ["donor", "donor"], ["blood_type", "type", "ltr"], ["type", "donation", "donationType"], ["outcome", "status", "status"]],
  transfused30: [["time", "time", "ltr"], ["barcode", "barcode", "ltr"], ["blood_type", "type", "ltr"], ["product", "product", "product"]],
  wasteRate: [["barcode", "barcode", "ltr"], ["blood_type", "type", "ltr"], ["product", "product", "product"], ["reason", "reason", "waste"], ["note", "note"], ["expires", "expires", "ltr"]],
  staff: [["name", "name"], ["role", "role", "roleName"], ["last_login", "lastLogin", "ltr"]],
};

/** The rows behind one tile of the overview. Mounted with key={name}, so each tile loads afresh. */
function Details({ name, onClose }) {
  const { t } = useLanguage();
  const [rows, setRows] = useState(null);
  const [error, setError] = useState("");

  useEffect(() => {
    api.get(`/manager/overview/${name}`).then((res) => setRows(res.data)).catch((err) => setError(errorMessage(err) ?? t("error.connection")));
  }, [name]); // eslint-disable-line react-hooks/exhaustive-deps

  function show(value, kind) {
    if (value === null || value === undefined || value === "") return "—";
    if (kind === "ltr") return <span dir="ltr">{value}</span>;
    if (kind === "level") return <span className={`badge ${value === "critical" ? "red" : "amber"}`}>{t(`manager.level.${value}`)}</span>;
    if (kind) return t(`${kind}.${value}`);
    return value;
  }

  const columns = DETAIL_COLUMNS[name];

  return (
    <section className="card details-card">
      <div className="details-head">
        <h3>{t(`manager.stat.${name}`)}{rows ? ` (${rows.length})` : ""}</h3>
        <button className="secondary" onClick={onClose}>{t("common.close")}</button>
      </div>
      {error && <p className="error">{error}</p>}
      {!rows && !error && <Loading />}
      {rows && rows.length === 0 && <p className="hint">{t("manager.detailsEmpty")}</p>}
      {rows && rows.length > 0 && (
        <div className="table-scroll">
          <table className="table">
            <thead><tr>{columns.map(([field, header]) => <th key={field}>{t(`manager.col.${header}`)}</th>)}</tr></thead>
            <tbody>
              {rows.map((row, i) => (
                <tr key={i}>{columns.map(([field, , kind]) => <td key={field}>{show(row[field], kind)}</td>)}</tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {rows?.length === 100 && <p className="hint">{t("manager.detailsLimit")}</p>}
    </section>
  );
}
