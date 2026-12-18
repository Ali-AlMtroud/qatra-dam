import { useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import { LineChart } from "../../components/charts";
import Loading from "../../components/Loading";
import { useLanguage } from "../../i18n/useLanguage";

const VITALS = ["hemoglobin", "blood_pressure", "pulse", "temperature"];

/** Health tracking: the vital signs of each donation against the accepted ranges, lab outcome, deferrals. */
export default function HealthTracking() {
  const { t } = useLanguage();
  const [data, setData] = useState(null);
  const [error, setError] = useState("");

  useEffect(() => {
    api.get("/donor/health").then((res) => setData(res.data)).catch((err) => setError(errorMessage(err) ?? t("error.connection")));
  }, []); // eslint-disable-line react-hooks/exhaustive-deps

  if (error) return <p className="error">{error}</p>;
  if (!data) return <Loading />;

  const r = data.ranges;
  const rangeText = {
    hemoglobin: `≥ ${r.hemoglobin.min} g/dL`,
    blood_pressure: `${r.systolic.min}–${r.systolic.max} / ≤ ${r.diastolic.max}`,
    pulse: `${r.pulse.min}–${r.pulse.max}`,
    temperature: `≤ ${r.temperature.max} °C`,
  };
  const visits = [...data.visits].reverse();   // newest first in the table

  return (
    <>
      <ul className="facts">
        <li>{t("health.bloodType", { value: data.blood_type === "Unknown" ? t("home.bloodTypeUnknown") : data.blood_type })}</li>
        <li>{t("health.donations", { n: data.donations })}</li>
        {data.last_donation && <li>{t("health.lastDonation", { date: data.last_donation })}</li>}
        <li>{t(`medical.${data.medical_status}`)}</li>
      </ul>

      {data.visits.length === 0 ? (
        <section className="card"><p className="hint">{t("health.empty")}</p></section>
      ) : (
        <>
          <VitalCharts visits={data.visits} ranges={r} />

          <section className="card">
            <h3>{t("health.visits")}</h3>
            <div className="table-scroll">
              <table className="table">
                <thead>
                  <tr>
                    <th>{t("donor.date")}</th>
                    {VITALS.map((v) => <th key={v}>{t(`health.${v}`)}<span className="hint range" dir="ltr">{rangeText[v]}</span></th>)}
                    <th>{t("health.result")}</th>
                  </tr>
                </thead>
                <tbody>
                  {visits.map((v) => (
                    <tr key={v.id}>
                      <td><span dir="ltr">{v.date}</span><span className="hint range">{v.facility}</span></td>
                      {VITALS.map((k) => (
                        <td key={k} className={v[k].flag ? "out-of-range" : ""} dir="ltr">
                          {v[k].value}{v[k].flag && <span> {v[k].flag === "low" ? "↓" : "↑"}</span>}
                        </td>
                      ))}
                      <td>{v.outcome === "Clinical Deferral" ? t("status.Clinical Deferral") : v.lab ? t(`health.lab.${v.lab}`) : "-"}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <p className="hint">{t("health.legend")}</p>
          </section>
        </>
      )}

      {data.deferrals.length > 0 && (
        <section className="card">
          <h3>{t("health.deferrals")}</h3>
          <ul className="facts plain">
            {data.deferrals.map((d, i) => (
              <li key={i} className={d.active ? "warn-text" : ""}>
                {d.reason} – {d.until ? t("health.deferredRange", { from: d.from, until: d.until }) : t("health.permanent")}
              </li>
            ))}
          </ul>
        </section>
      )}
    </>
  );
}

/** The three vital signs the donor follows over time: one chart at a time, chosen with the tabs. */
function VitalCharts({ visits, ranges: r }) {
  const { t } = useLanguage();
  const [which, setWhich] = useState("hemoglobin");

  const charts = {
    hemoglobin: {
      unit: "g/dL",
      series: [{ label: t("health.hemoglobin"), values: visits.map((v) => v.hemoglobin.value), flags: visits.map((v) => v.hemoglobin.flag) }],
      limits: [r.hemoglobin.min],
      hint: t("health.hbHint", { min: r.hemoglobin.min }),
    },
    blood_pressure: {
      unit: "mmHg",
      series: [
        { label: t("health.systolic"), values: visits.map((v) => v.blood_pressure.systolic), flags: visits.map((v) => v.blood_pressure.flag) },
        { label: t("health.diastolic"), values: visits.map((v) => v.blood_pressure.diastolic), flags: visits.map(() => null), second: true },
      ],
      limits: [r.systolic.min, r.systolic.max, r.diastolic.max],
      hint: t("health.bpHint", { min: r.systolic.min, max: r.systolic.max, dmax: r.diastolic.max }),
    },
    pulse: {
      unit: t("health.bpm"),
      series: [{ label: t("health.pulse"), values: visits.map((v) => v.pulse.value), flags: visits.map((v) => v.pulse.flag) }],
      limits: [r.pulse.min, r.pulse.max],
      hint: t("health.pulseHint", { min: r.pulse.min, max: r.pulse.max }),
    },
  };
  const c = charts[which];

  return (
    <section className="card">
      <h3>{t("health.trends")}</h3>
      <div className="tabs chart-tabs">
        {Object.keys(charts).map((k) => (
          <button key={k} className={k === which ? "active" : ""} onClick={() => setWhich(k)}>{t(`health.${k}`)}</button>
        ))}
      </div>
      <LineChart key={which} dates={visits.map((v) => v.date)} {...c} />
      {c.series.length > 1 && (
        <p className="chart-legend">{c.series.map((s) => <span key={s.label} className={s.second ? "second" : ""}>{s.label}</span>)}</p>
      )}
      <p className="hint">{c.hint}</p>
    </section>
  );
}
