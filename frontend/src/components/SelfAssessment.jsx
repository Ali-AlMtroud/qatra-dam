import { useLanguage } from "../i18n/useLanguage";
import { questionsFor } from "./questions";

/** Yes / no answers to the health questions (see questions.js). */
export default function SelfAssessment({ gender, answers, onChange, name = "q" }) {
  const { t } = useLanguage();

  return questionsFor(gender).map((q) => (
    <div key={q} className="question">
      <span>{t(`question.${q}`)}</span>
      <span className="yes-no">
        <label><input type="radio" name={`${name}-${q}`} checked={answers[q] === true} onChange={() => onChange({ ...answers, [q]: true })} />{t("common.yes")}</label>
        <label><input type="radio" name={`${name}-${q}`} checked={answers[q] === false} onChange={() => onChange({ ...answers, [q]: false })} />{t("common.no")}</label>
      </span>
    </div>
  ));
}
