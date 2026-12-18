import { useLanguage } from "../i18n/useLanguage";

/** Spinner with "Loading..." while a screen waits for the server. */
export default function Loading() {
  const { t } = useLanguage();

  return (
    <p className="loading" role="status">
      <span className="spinner" aria-hidden="true" />
      {t("common.loading")}
    </p>
  );
}
