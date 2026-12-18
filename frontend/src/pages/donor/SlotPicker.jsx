import { useEffect, useState } from "react";
import api from "../../api";
import Loading from "../../components/Loading";
import { useLanguage } from "../../i18n/useLanguage";

const BOOKING_DAYS = 14;

function nextDays() {
  const days = [];
  for (let i = 0; i <= BOOKING_DAYS; i++) {
    const d = new Date();
    d.setDate(d.getDate() + i);
    days.push(d);
  }
  return days;
}

const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;

/** Date chips for the next 14 days, then the free times of the chosen day. Calls onPick(date, time). */
export default function SlotPicker({ facilityId, donationType, onPick, busy = false }) {
  const { t, lang } = useLanguage();
  const [date, setDate] = useState(iso(new Date()));
  const [loaded, setLoaded] = useState({ key: null, slots: null });

  // the times shown always belong to the chosen day: a late answer for another day is ignored
  const key = `${facilityId}|${date}|${donationType}`;
  const slots = loaded.key === key ? loaded.slots : null;
  useEffect(() => {
    let current = true;
    api.get("/donor/slots", { params: { facility_id: facilityId, date, donation_type: donationType } })
      .then((res) => current && setLoaded({ key, slots: res.data }))
      .catch(() => current && setLoaded({ key, slots: [] }));
    return () => { current = false; };
  }, [facilityId, date, donationType, key]);

  const label = (d) => d.toLocaleDateString(lang === "ar" ? "ar-SY" : "en-GB", { weekday: "short", day: "numeric", month: "short" });

  return (
    <div className="slot-picker">
      <div className="chips">
        {nextDays().map((d) => (
          <button type="button" key={iso(d)} className={`chip ${iso(d) === date ? "active" : ""}`} onClick={() => setDate(iso(d))}>
            {label(d)}
          </button>
        ))}
      </div>
      {slots === null && <Loading />}
      {slots?.length === 0 && <p className="hint">{t("book.noSlots")}</p>}
      <div className="chips">
        {slots?.map((s) => (
          <button type="button" key={s.time} className="chip time" disabled={busy} onClick={() => onPick(date, s.time)} dir="ltr">
            {s.time}
          </button>
        ))}
      </div>
    </div>
  );
}
