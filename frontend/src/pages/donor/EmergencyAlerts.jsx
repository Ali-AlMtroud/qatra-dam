import { useCallback, useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import { questionsFor } from "../../components/questions";
import SelfAssessment from "../../components/SelfAssessment";
import { useLanguage } from "../../i18n/useLanguage";

/** Keeps a blood type such as "A-" left-to-right inside an Arabic sentence (Unicode isolate marks). */
const ltr = (text) => `\u2066${text}\u2069`;

/**
 * Emergency calls addressed to this donor (service 3 chose them): accept -> health questions -> emergency appointment,
 * or decline. Checked again every 30 seconds while the page is open.
 */
export default function EmergencyAlerts({ me, onBooked }) {
  const { t } = useLanguage();
  const [calls, setCalls] = useState([]);
  const [answering, setAnswering] = useState(null);   // the call being accepted (questions shown)
  const [answers, setAnswers] = useState({});
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");

  const load = useCallback(() => api.get("/donor/emergencies").then((res) => setCalls(res.data)).catch(() => {}), []);
  useEffect(() => {
    load();
    const timer = setInterval(load, 30000);
    return () => clearInterval(timer);
  }, [load]);

  async function respond(call, accept) {
    setError("");
    try {
      const { data } = await api.post(`/donor/emergencies/${call.id}`, accept ? { accept, self_assessment: answers } : { accept });
      setAnswering(null);
      setAnswers({});
      setMessage(accept ? t("emergency.booked", { facility: data.appointment.facility, time: data.appointment.scheduled_time }) : t("emergency.declined"));
      load();
      if (accept) onBooked();
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
      load();
    }
  }

  const pending = calls.filter((c) => c.response === "Pending");
  if (pending.length === 0 && !message) return null;
  const answered = questionsFor(me.gender).every((q) => answers[q] !== undefined);

  return (
    <section className="card emergency-card">
      <h3>{t("emergency.title")}</h3>
      {message && <p className="success">{message}</p>}
      {pending.map((c) => (
        <div key={c.id} className="emergency-call">
          <div className="emergency-head">
            <span className="blood-drop" dir="ltr"><span>{c.blood_type}</span></span>
            <div>
              <strong>{t("emergency.needs", { facility: c.facility, type: ltr(c.blood_type) })}</strong>
              <p className="hint">{t(`emergency.urgency.${c.urgency}`)} – <span dir="ltr">{c.notified_at}</span></p>
            </div>
          </div>
          {answering === c.id ? (
            <>
              <p className="hint">{t("emergency.questionsHint")}</p>
              <SelfAssessment gender={me.gender} answers={answers} onChange={setAnswers} name={`e${c.id}`} />
              <div className="row">
                <button disabled={!answered} onClick={() => respond(c, true)}>{t("emergency.confirm")}</button>
                <button className="secondary" onClick={() => setAnswering(null)}>{t("common.back")}</button>
              </div>
            </>
          ) : (
            <div className="row">
              <button onClick={() => { setAnswering(c.id); setMessage(""); }}>{t("emergency.accept")}</button>
              <button className="secondary" onClick={() => respond(c, false)}>{t("emergency.decline")}</button>
            </div>
          )}
        </div>
      ))}
      {error && <p className="error">{error}</p>}
      <p className="hint">{t("emergency.skipQueue")}</p>
    </section>
  );
}
