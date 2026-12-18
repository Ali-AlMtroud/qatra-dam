import { QRCodeSVG } from "qrcode.react";
import { useCallback, useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import QrScanner from "../../components/QrScanner";
import { useLanguage } from "../../i18n/useLanguage";

const BLOOD_TYPES = ["A+", "A-", "B+", "B-", "AB+", "AB-", "O+", "O-"];

/** Nurse: today's donors, QR check-in, vital signs, deferral, blood draw and bag labels (Figure 3-3). */
export default function NurseHome() {
  const { t } = useLanguage();
  const [today, setToday] = useState([]);
  const [current, setCurrent] = useState(null);
  const [scanning, setScanning] = useState(false);
  const [manual, setManual] = useState("");
  const [error, setError] = useState("");

  const loadToday = useCallback(() => api.get("/nurse/today").then((res) => setToday(res.data)), []);
  useEffect(() => {
    loadToday();
  }, [loadToday]);

  async function checkIn(token) {
    setScanning(false);
    setError("");
    try {
      const { data } = await api.post("/nurse/check-in", { qr_token: token });
      setCurrent(data);
      setManual("");
      loadToday();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  const onScan = useCallback((token) => checkIn(token), []);   // eslint-disable-line react-hooks/exhaustive-deps

  async function open(id) {
    setError("");
    setCurrent((await api.get(`/nurse/appointments/${id}`)).data);
  }

  // today's list under one heading per hour (09:00, 10:00, ...)
  const hours = [];
  for (const a of today) {
    const hour = `${a.time.slice(0, 2)}:00`;
    if (hours.at(-1)?.hour !== hour) hours.push({ hour, items: [] });
    hours.at(-1).items.push(a);
  }

  return (
    <>
      <section className="card">
        <h3>{t("nurse.checkIn")}</h3>
        <div className="row">
          <button onClick={() => setScanning(true)}>{t("nurse.scanQr")}</button>
          <form className="row inline" onSubmit={(e) => { e.preventDefault(); checkIn(manual); }}>
            <input value={manual} onChange={(e) => setManual(e.target.value)} placeholder={t("nurse.qrManual")} dir="ltr" />
            <button className="secondary">{t("nurse.checkInButton")}</button>
          </form>
        </div>
        {error && <p className="error">{error}</p>}
      </section>

      <WalkIn onCheckedIn={(id) => { open(id); loadToday(); }} />


      {scanning && <QrScanner onResult={onScan} onClose={() => setScanning(false)} />}

      {current && <DonationPanel appointment={current} onChange={(a) => { setCurrent(a); loadToday(); }} onClose={() => setCurrent(null)} />}

      <Beds refresh={today} />

      <section className="card">
        <h3>{t("nurse.today")}</h3>
        {today.length === 0 ? <p className="hint">{t("nurse.noAppointments")}</p> : (
          <table className="table clickable">
            <thead><tr><th>{t("nurse.time")}</th><th>{t("nurse.donor")}</th><th>{t("donor.type")}</th><th>{t("donor.status")}</th></tr></thead>
            {hours.map(({ hour, items }) => (
              <tbody key={hour}>
                <tr className="hour-row">
                  <th colSpan={4}><span dir="ltr">{hour}</span> · {t("nurse.hourCount", { n: items.length })}</th>
                </tr>
                {items.map((a) => (
                  <tr key={a.id} onClick={() => a.status !== "Scheduled" && open(a.id)} className={a.status === "Scheduled" ? "" : "link-row"}>
                    <td dir="ltr">{a.time}</td>
                    <td>
                      {a.donor.name} <span className="hint" dir="ltr">{a.donor.blood_type}</span>
                      {a.is_emergency && <span className="badge red">{t("nurse.emergencyBadge")}</span>}
                    </td>
                    <td>{t(`donationType.${a.donation_type}`)}</td>
                    <td>{t(`status.${a.outcome ?? a.status}`)}</td>
                  </tr>
                ))}
              </tbody>
            ))}
          </table>
        )}
      </section>
    </>
  );
}

/**
 * Walk-in emergency donor: the nurse finds the donor by phone or national ID and checks them in at once for one of the
 * facility's open calls, outside the shift capacity.
 */
function WalkIn({ onCheckedIn }) {
  const { t } = useLanguage();
  const [opened, setOpened] = useState(false);
  const [calls, setCalls] = useState(null);
  const [query, setQuery] = useState("");
  const [donor, setDonor] = useState(null);
  const [callId, setCallId] = useState("");
  const [error, setError] = useState("");

  function show() {
    setOpened(true);
    setError("");
    api.get("/emergency/open").then((res) => setCalls(res.data)).catch((err) => setError(errorMessage(err) ?? t("error.connection")));
  }

  function hide() {
    setOpened(false);
    setDonor(null);
    setQuery("");
  }

  async function find(e) {
    e.preventDefault();
    setError("");
    setDonor(null);
    try {
      const { data } = await api.get("/nurse/donors", { params: { q: query } });
      setDonor(data);
      const match = calls.find((c) => c.blood_type === data.blood_type) ?? calls[0];
      setCallId(match ? String(match.id) : "");
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  async function checkIn() {
    setError("");
    try {
      const { data } = await api.post("/emergency/walk-in", { emergency_id: Number(callId), donor_id: donor.id });
      hide();
      onCheckedIn(data.appointment_id);
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  if (!opened) {
    return <button className="walk-in-button" onClick={show}>{t("nurse.walkIn")}</button>;
  }

  return (
    <section className="card walk-in">
      <div className="card-top">
        <h3>{t("nurse.walkIn")}</h3>
        <button className="secondary" onClick={hide}>{t("common.close")}</button>
      </div>
      {calls && calls.length === 0 && <p className="hint">{t("nurse.noOpenCalls")}</p>}
      {calls && calls.length > 0 && (
        <>
          <form className="row inline" onSubmit={find}>
            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder={t("nurse.findDonor")} dir="ltr" required />
            <button className="secondary">{t("nurse.find")}</button>
          </form>
          {donor && (
            <div className="walk-in-donor">
              <ul className="facts grid">
                <li><strong>{donor.name}</strong></li>
                <li>{t("home.bloodType", { value: donor.blood_type === "Unknown" ? t("home.bloodTypeUnknown") : `⁦${donor.blood_type}⁩` })}</li>
                <li>{t("nurse.age")}: {donor.age}</li>
                <li>{t("nurse.gender")}: {t(`gender.${donor.gender}`)}</li>
              </ul>
              {donor.eligible ? (
                <>
                  <label>{t("nurse.forCall")}
                    <select value={callId} onChange={(e) => setCallId(e.target.value)}>
                      {calls.map((c) => (
                        <option key={c.id} value={c.id}>
                          {`⁦${c.blood_type}⁩ – ${t(`product.${c.product}`)} – ${t(`emergency.urgency.${c.urgency}`)} (${c.accepted}/${c.target})`}
                        </option>
                      ))}
                    </select>
                  </label>
                  <button onClick={checkIn}>{t("nurse.walkInConfirm")}</button>
                </>
              ) : (
                <p className="warn-text">{donor.medical_status === "Permanent Deferral" ? t("nurse.permanentlyDeferred") : t("nurse.notEligibleFor", { days: donor.remaining_days })}</p>
              )}
            </div>
          )}
        </>
      )}
      {error && <p className="error">{error}</p>}
    </section>
  );
}

/** Today's beds: free, occupied, or sterilizing with a countdown until the next donor may lie down. */
function Beds({ refresh }) {
  const { t } = useLanguage();
  const [beds, setBeds] = useState([]);
  const [now, setNow] = useState(() => Date.now());
  const [loadedAt, setLoadedAt] = useState(() => Date.now());

  useEffect(() => {
    const load = () => api.get("/nurse/beds").then((res) => { setBeds(res.data); setLoadedAt(Date.now()); }).catch(() => {});
    load();
    const poll = setInterval(load, 30000);
    const tick = setInterval(() => setNow(Date.now()), 1000);
    return () => { clearInterval(poll); clearInterval(tick); };
  }, [refresh]);

  if (beds.length === 0) return null;
  const passed = Math.floor((now - loadedAt) / 1000);

  return (
    <section className="card">
      <h3>{t("nurse.beds")}</h3>
      <div className="beds">
        {beds.map((b) => {
          const left = b.state === "sterilizing" ? Math.max(0, b.seconds_left - passed) : 0;
          const state = b.state === "sterilizing" && left === 0 ? "free" : b.state;
          return (
            <div key={b.bed} className={`bed ${state}`}>
              <strong>{t("nurse.bedNo", { n: b.bed })}</strong>
              <span>{t(`nurse.bed.${state}`)}</span>
              {state === "sterilizing" && <span className="countdown" dir="ltr">{`${Math.floor(left / 60)}:${String(left % 60).padStart(2, "0")}`}</span>}
            </div>
          );
        })}
      </div>
      <p className="hint">{t("nurse.sterilizationHint")}</p>
    </section>
  );
}

/** One donor after check-in: identity, then the step that matches the appointment's status. */
function DonationPanel({ appointment: a, onChange, onClose }) {
  const { t } = useLanguage();
  const [error, setError] = useState("");
  const [result, setResult] = useState(null);
  const [vitals, setVitals] = useState({ blood_pressure: "", hemoglobin: "", pulse: "", temperature: "" });
  const [bed, setBed] = useState("");
  const [idChecked, setIdChecked] = useState(false);
  const [finish, setFinish] = useState({ complication_notes: "", incomplete: false, blood_type: "" });
  const [defer, setDefer] = useState(null);

  async function call(path, body, after) {
    setError("");
    try {
      const { data } = await api.post(`/nurse/appointments/${a.id}/${path}`, body);
      const fresh = (await api.get(`/nurse/appointments/${a.id}`)).data;
      onChange(fresh);
      after?.(data);
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
    }
  }

  const d = a.donor;
  const failedAnswers = Object.entries(a.self_assessment ?? {}).filter(([q, v]) => q === "medications" ? v : false);

  return (
    <section className="card wide">
      <div className="card-top">
        <h3>{d.name}</h3>
        <button className="secondary" onClick={onClose}>{t("common.close")}</button>
      </div>

      {a.previous_complications?.length > 0 && (
        <div className="complication-alert" role="alert">
          <strong>{t("nurse.pastComplications")}</strong>
          <ul>
            {a.previous_complications.map((c) => (
              <li key={c.date}>{t("nurse.complicationOn", { notes: c.notes || t("nurse.complicationNoNotes"), date: `⁦${c.date}⁩` })}</li>
            ))}
          </ul>
        </div>
      )}

      {d.national_id && (
        <ul className="facts grid">
          <li>{t("nurse.nationalId")}: <span dir="ltr">{d.national_id}</span></li>
          <li>{t("nurse.age")}: {d.age}</li>
          <li>{t("nurse.gender")}: {t(`gender.${d.gender}`)}</li>
          <li>{t("home.bloodType", { value: d.blood_type === "Unknown" ? t("home.bloodTypeUnknown") : `⁦${d.blood_type}⁩` })}</li>
          <li>{t(`donationType.${a.donation_type}`)} – {t(`status.${a.outcome ?? a.status}`)}</li>
          {a.is_emergency && <li><span className="badge red">{t("nurse.emergencyBadge")}</span></li>}
          {a.draw_started_at && <li>{t("nurse.drawStarted")}: <span dir="ltr">{a.draw_started_at}</span></li>}
          {failedAnswers.length > 0 && <li className="warn-text">{t("nurse.takesMedication")}</li>}
          {d.eligible === false && <li className="warn-text">{t("nurse.notEligible")}</li>}
        </ul>
      )}

      {a.status === "Checked In" && !a.vitals && (
        <form onSubmit={(e) => { e.preventDefault(); call("vitals", vitals, setResult); }}>
          <h4>{t("nurse.vitals")}</h4>
          <div className="grid4">
            <label>{t("nurse.bp")}<input value={vitals.blood_pressure} onChange={(e) => setVitals({ ...vitals, blood_pressure: e.target.value })} placeholder="120/80" required dir="ltr" /></label>
            <label>{t("nurse.hb")}<input type="number" step="0.1" value={vitals.hemoglobin} onChange={(e) => setVitals({ ...vitals, hemoglobin: e.target.value })} required dir="ltr" /></label>
            <label>{t("nurse.pulse")}<input type="number" value={vitals.pulse} onChange={(e) => setVitals({ ...vitals, pulse: e.target.value })} required dir="ltr" /></label>
            <label>{t("nurse.temp")}<input type="number" step="0.1" value={vitals.temperature} onChange={(e) => setVitals({ ...vitals, temperature: e.target.value })} required dir="ltr" /></label>
          </div>
          <button>{t("nurse.saveVitals")}</button>
        </form>
      )}

      {a.status === "Checked In" && a.vitals && (
        <form onSubmit={(e) => { e.preventDefault(); call("start", { bed_number: Number(bed), id_checked: idChecked }); }}>
          <p className="hint">{t("nurse.vitalsOk", a.vitals)}</p>
          <label>{t("nurse.bed")}<input type="number" min="1" value={bed} onChange={(e) => setBed(e.target.value)} required dir="ltr" /></label>
          <label className="check id-check">
            <input type="checkbox" checked={idChecked} onChange={(e) => setIdChecked(e.target.checked)} required />
            {t("nurse.idChecked", { id: d.national_id ?? "" })}
          </label>
          <button disabled={!idChecked}>{t("nurse.startDraw")}</button>
        </form>
      )}

      {a.status === "In Progress" && (
        <form onSubmit={(e) => { e.preventDefault(); call("complete", { ...finish, blood_type: finish.blood_type || undefined }, setResult); }}>
          <p className="hint">{t("nurse.drawing", { bed: a.bed_number })}</p>
          {d.blood_type === "Unknown" && (
            <label>{t("nurse.bedsideType")}
              <select value={finish.blood_type} onChange={(e) => setFinish({ ...finish, blood_type: e.target.value })} required={!finish.incomplete} dir="ltr">
                <option value="" />
                {BLOOD_TYPES.map((b) => <option key={b}>{b}</option>)}
              </select>
            </label>
          )}
          <label>{t("nurse.complications")}<textarea value={finish.complication_notes} onChange={(e) => setFinish({ ...finish, complication_notes: e.target.value })} rows={2} /></label>
          <label className="check"><input type="checkbox" checked={finish.incomplete} onChange={(e) => setFinish({ ...finish, incomplete: e.target.checked })} />{t("nurse.incomplete")}</label>
          <button>{t("nurse.completeDraw")}</button>
        </form>
      )}

      {["Checked In", "In Progress"].includes(a.status) && (
        defer ? (
          <form onSubmit={(e) => { e.preventDefault(); call("defer", { reason: defer.reason, days: Number(defer.days) }, setResult); setDefer(null); }}>
            <div className="grid4">
              <label>{t("nurse.deferReason")}<input value={defer.reason} onChange={(e) => setDefer({ ...defer, reason: e.target.value })} required /></label>
              <label>{t("nurse.deferDays")}<input type="number" min="1" max="365" value={defer.days} onChange={(e) => setDefer({ ...defer, days: e.target.value })} required dir="ltr" /></label>
            </div>
            <button className="danger">{t("nurse.confirmDefer")}</button>
          </form>
        ) : (
          <button className="link" onClick={() => setDefer({ reason: "", days: 14 })}>{t("nurse.manualDefer")}</button>
        )
      )}

      {result?.deferred && <p className="warn-text">{t("nurse.deferred", { reason: result.reason, until: result.until })}</p>}

      {result?.barcodes && (
        <div>
          <p className="success">{result.barcodes.length ? t("nurse.bagsCreated") : t("nurse.noBags")}</p>
          <div className="labels">
            {result.barcodes.map((code) => (
              <div key={code} className="bag-label">
                <QRCodeSVG value={code} size={96} />
                <span dir="ltr">{code}</span>
              </div>
            ))}
          </div>
          {result.barcodes.length > 0 && <button className="secondary" onClick={() => window.print()}>{t("nurse.printLabels")}</button>}
        </div>
      )}

      {error && <p className="error">{error}</p>}
    </section>
  );
}
