import { QRCodeSVG } from "qrcode.react";
import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import api, { errorMessage } from "../../api";
import Loading from "../../components/Loading";
import { useLanguage } from "../../i18n/useLanguage";
import { questionsFor } from "../../components/questions";
import SelfAssessment from "../../components/SelfAssessment";
import SlotPicker from "./SlotPicker";

const TYPES = ["Whole Blood", "Plasma", "Platelets", "Double Red Cells"];
const REASON_CLASS = { urgent_need: "badge red", nearest: "badge green", free_slots: "badge blue", balanced: "badge" };

/**
 * Book Appointment (Table 3-3, Figure 3-8): self-assessment -> hospitals sorted by need (service 1) -> time -> QR code.
 */
export default function BookAppointment({ me }) {
  const { t } = useLanguage();
  const [step, setStep] = useState("questions");
  const [answers, setAnswers] = useState({});
  const [type, setType] = useState("Whole Blood");
  const [recommended, setRecommended] = useState({ type: null, list: null });   // the list and the donation type it was asked for
  const [hospital, setHospital] = useState(null);
  const [booked, setBooked] = useState(null);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  const answered = questionsFor(me.gender).every((q) => answers[q] !== undefined);

  // service 1 for the chosen donation type; while it loads (or after a type change) the list is null
  const hospitals = recommended.type === type ? recommended.list : null;
  useEffect(() => {
    if (step !== "hospital") return undefined;
    let current = true;
    api.get("/donor/recommend-hospitals", { params: { donation_type: type } })
      .then((res) => current && setRecommended({ type, list: res.data.hospitals }))
      .catch((err) => {
        if (!current) return;
        setError(errorMessage(err) ?? t("error.connection"));
        setRecommended({ type, list: [] });
      });
    return () => { current = false; };
  }, [step, type, t]);

  async function book(date, time) {
    setBusy(true);
    setError("");
    try {
      const { data } = await api.post("/donor/appointments", {
        facility_id: hospital.facility_id, donation_type: type, scheduled_time: `${date} ${time}`, self_assessment: answers,
      });
      setBooked(data);
      setStep("done");
    } catch (err) {
      setError(errorMessage(err) ?? t("error.connection"));
      if (err.response?.data?.errors?.self_assessment) setStep("questions");
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="card wide">
      <h3>{t("book.title")}</h3>
      <ol className="steps">
        {["questions", "hospital", "time", "done"].map((s) => <li key={s} className={s === step ? "active" : ""}>{t(`book.step.${s}`)}</li>)}
      </ol>

      {step === "questions" && (
        <>
          <p className="hint">{t("book.questionsHint")}</p>
          <SelfAssessment gender={me.gender} answers={answers} onChange={setAnswers} />
          {error && <p className="error">{error}</p>}
          <button disabled={!answered} onClick={() => { setError(""); setStep("hospital"); }}>{t("common.continue")}</button>
        </>
      )}

      {step === "hospital" && (
        <>
          <label>{t("book.type")}
            <select value={type} onChange={(e) => setType(e.target.value)}>
              {TYPES.filter((x) => x !== "Double Red Cells" || me.gender === "Male").map((x) => <option key={x} value={x}>{t(`donationType.${x}`)}</option>)}
            </select>
          </label>
          <p className="hint">{t("book.sortedByNeed")}</p>
          {hospitals === null && <Loading />}
          {hospitals?.length === 0 && <p className="hint">{t("book.noHospitals")}</p>}
          <ul className="hospital-list">
            {hospitals?.map((h, i) => (
              <li key={h.facility_id} onClick={() => { setHospital(h); setStep("time"); }}>
                <strong>{i + 1}. {h.name}</strong>
                <span className={REASON_CLASS[h.reason]}>{t(`reason.${h.reason}`)}</span>
                <span className="hint">{t("book.distance", { km: h.distance_km })}</span>
              </li>
            ))}
          </ul>
          {error && <p className="error">{error}</p>}
          <button className="secondary" onClick={() => setStep("questions")}>{t("common.back")}</button>
        </>
      )}

      {step === "time" && hospital && (
        <>
          <p><strong>{hospital.name}</strong> – {t(`donationType.${type}`)}</p>
          <SlotPicker facilityId={hospital.facility_id} donationType={type} onPick={book} busy={busy} />
          {error && <p className="error">{error}</p>}
          <button className="secondary" onClick={() => setStep("hospital")}>{t("common.back")}</button>
        </>
      )}

      {step === "done" && booked && (
        <div className="booked">
          <p className="success">{t("book.done")}</p>
          <QRCodeSVG value={booked.qr_token} size={200} />
          <p><strong>{booked.facility}</strong></p>
          <p dir="ltr">{booked.scheduled_time}</p>
          <p className="hint">{t("donor.showQr")}</p>
          <Link className="button-link" to="/">{t("common.home")}</Link>
        </div>
      )}
    </section>
  );
}
