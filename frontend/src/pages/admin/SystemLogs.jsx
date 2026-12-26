import { Fragment, useEffect, useState } from "react";
import api from "../../api";
import Loading from "../../components/Loading";
import { auditLabel } from "../../components/auditLabel";
import { useLanguage } from "../../i18n/useLanguage";
import { formatNumber } from "../../format";

const EMPTY = { q: "", facility_id: "", from: "", to: "" };

/** System admin: the central audit trail of every facility, with filters by text, facility and dates. */
export default function SystemLogs() {
  const { t } = useLanguage();
  const [facilities, setFacilities] = useState([]);
  const [filters, setFilters] = useState(EMPTY);
  const [query, setQuery] = useState({ ...EMPTY, page: 1 });
  const [loaded, setLoaded] = useState({ key: null, data: null });
  const [open, setOpen] = useState(null);

  useEffect(() => {
    api.get("/admin/facilities").then((res) => setFacilities(res.data));
  }, []);

  const key = JSON.stringify(query);
  const data = loaded.key === key ? loaded.data : null;
  useEffect(() => {
    let current = true;
    const params = Object.fromEntries(Object.entries(query).filter(([, v]) => v !== ""));
    api.get("/admin/logs", { params }).then((res) => current && setLoaded({ key, data: res.data }));
    return () => { current = false; };
  }, [key]); // eslint-disable-line react-hooks/exhaustive-deps

  const set = (k) => (e) => setFilters({ ...filters, [k]: e.target.value });

  return (
    <section className="card">
      <h3>{t("admin.logs")}{data ? ` (${formatNumber(data.total)})` : ""}</h3>
      <form onSubmit={(e) => { e.preventDefault(); setQuery({ ...filters, q: filters.q.trim(), page: 1 }); }}>
        <div className="grid4">
          <label>{t("accounts.search")}<input value={filters.q} onChange={set("q")} placeholder={t("admin.logsSearch")} /></label>
          <label>{t("accounts.facility")}
            <select value={filters.facility_id} onChange={set("facility_id")}>
              <option value="">{t("admin.allFacilities")}</option>
              {facilities.map((f) => <option key={f.id} value={f.id}>{f.name}</option>)}
            </select>
          </label>
          <label>{t("admin.from")}<input type="date" value={filters.from} onChange={set("from")} dir="ltr" /></label>
          <label>{t("admin.to")}<input type="date" value={filters.to} onChange={set("to")} dir="ltr" /></label>
        </div>
        <div className="row">
          <button className="secondary">{t("accounts.searchButton")}</button>
          <button type="button" className="link" onClick={() => { setFilters(EMPTY); setQuery({ ...EMPTY, page: 1 }); }}>{t("admin.clearFilters")}</button>
        </div>
      </form>
      {!data ? <Loading /> : (
        <>
          <div className="table-scroll">
            <table className="table clickable">
              <thead><tr><th>{t("manager.time")}</th><th>{t("manager.who")}</th><th>{t("accounts.facility")}</th><th>{t("manager.action")}</th><th>{t("manager.record")}</th></tr></thead>
              <tbody>
                {data.items.map((l) => (
                  <Fragment key={l.id}>
                    <tr onClick={() => setOpen(open === l.id ? null : l.id)}>
                      <td dir="ltr">{l.time}</td>
                      <td>{l.staff ?? t("manager.system")}{l.role && <span className="hint range">{t(`roleName.${l.role}`)}</span>}</td>
                      <td>{l.facility ?? "—"}</td>
                      <td>{auditLabel(t, l.action)}<span className="hint range" dir="ltr">{l.action}</span></td>
                      <td dir="ltr">{l.entity} #{l.entity_id}</td>
                    </tr>
                    {open === l.id && l.details && (
                      <tr className="details-row">
                        <td colSpan={5}><pre dir="ltr">{JSON.stringify(l.details, null, 1)}</pre></td>
                      </tr>
                    )}
                  </Fragment>
                ))}
              </tbody>
            </table>
          </div>
          {data.items.length === 0 && <p className="hint">{t("accounts.empty")}</p>}
          <div className="row pager">
            <button className="secondary" disabled={data.page <= 1} onClick={() => setQuery({ ...query, page: data.page - 1 })}>{t("manager.prev")}</button>
            <span className="hint">{t("manager.page", { page: data.page, last: data.last_page })}</span>
            <button className="secondary" disabled={data.page >= data.last_page} onClick={() => setQuery({ ...query, page: data.page + 1 })}>{t("manager.next")}</button>
          </div>
          <p className="hint">{t("admin.logsHint")}</p>
        </>
      )}
    </section>
  );
}
