import { Fragment, useEffect, useState } from "react";
import api from "../../api";
import Loading from "../../components/Loading";
import { auditLabel } from "../../components/auditLabel";
import { useLanguage } from "../../i18n/useLanguage";

/** The audit trail of the facility: who changed what, when (written automatically by the Model Observer). */
export default function AuditTab() {
  const { t } = useLanguage();
  const [query, setQuery] = useState({ q: "", page: 1 });
  const [search, setSearch] = useState("");
  const [loaded, setLoaded] = useState({ key: null, data: null });
  const [open, setOpen] = useState(null);

  const key = `${query.q}|${query.page}`;
  const data = loaded.key === key ? loaded.data : null;
  useEffect(() => {
    let current = true;
    api.get("/manager/audit", { params: { q: query.q || undefined, page: query.page } })
      .then((res) => current && setLoaded({ key, data: res.data }));
    return () => { current = false; };
  }, [key]); // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <section className="card">
      <h3>{t("manager.audit")}</h3>
      <form className="row inline" onSubmit={(e) => { e.preventDefault(); setQuery({ q: search.trim(), page: 1 }); }}>
        <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t("manager.auditSearch")} dir="ltr" />
        <button className="secondary">{t("accounts.searchButton")}</button>
      </form>
      {!data ? <Loading /> : (
        <>
          <div className="table-scroll">
            <table className="table clickable">
              <thead><tr><th>{t("manager.time")}</th><th>{t("manager.who")}</th><th>{t("manager.action")}</th><th>{t("manager.record")}</th></tr></thead>
              <tbody>
                {data.items.map((l) => (
                  <Fragment key={l.id}>
                    <tr onClick={() => setOpen(open === l.id ? null : l.id)}>
                      <td dir="ltr">{l.time}</td>
                      <td>{l.staff ?? t("manager.system")}</td>
                      <td>{auditLabel(t, l.action)}<span className="hint range" dir="ltr">{l.action}</span></td>
                      <td dir="ltr">{l.entity} #{l.entity_id}</td>
                    </tr>
                    {open === l.id && l.details && (
                      <tr className="details-row">
                        <td colSpan={4}><pre dir="ltr">{JSON.stringify(l.details, null, 1)}</pre></td>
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
          <p className="hint">{t("manager.auditHint")}</p>
        </>
      )}
    </section>
  );
}
