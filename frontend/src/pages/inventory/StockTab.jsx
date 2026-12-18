import { useEffect, useState } from "react";
import api, { errorMessage } from "../../api";
import Loading from "../../components/Loading";
import { useLanguage } from "../../i18n/useLanguage";

const TYPES = ["A+", "A-", "B+", "B-", "AB+", "AB-", "O+", "O-"];

/** The stock matrix (blood type x product) against the safety thresholds, and the bags close to expiry. */
export default function StockTab() {
  const { t } = useLanguage();
  const [data, setData] = useState(null);
  const [error, setError] = useState("");

  useEffect(() => {
    api.get("/inventory/summary").then((res) => setData(res.data)).catch((err) => setError(errorMessage(err) ?? t("error.connection")));
  }, []); // eslint-disable-line react-hooks/exhaustive-deps

  if (error) return <p className="error">{error}</p>;
  if (!data) return <Loading />;

  const products = [...new Set(data.matrix.map((r) => r.product))];
  const cell = (type, product) => data.matrix.find((r) => r.blood_type === type && r.product === product);

  return (
    <>
      <section className="card">
        <h3>{t("inventory.stock")}</h3>
        <div className="table-scroll">
          <table className="table stock">
            <thead>
              <tr>
                <th>{t("inventory.product")}</th>
                {TYPES.map((type) => <th key={type} dir="ltr">{type}</th>)}
              </tr>
            </thead>
            <tbody>
              {products.map((product) => (
                <tr key={product}>
                  <th>{t(`product.${product}`)}</th>
                  {TYPES.map((type) => {
                    const c = cell(type, product);
                    return (
                      <td key={type} className={`stock-${c.status}`} title={t("inventory.cellHint", c)}>
                        <strong>{c.available}</strong>
                        <span className="hint range">{t("inventory.min", { n: c.min })}</span>
                        {c.incoming > 0 && <span className="hint range">{t("inventory.incoming", { n: c.incoming })}</span>}
                        {c.expiring > 0 && <span className="warn-text range">{t("inventory.expiringN", { n: c.expiring })}</span>}
                      </td>
                    );
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <p className="hint">
          <span className="legend stock-ok" /> {t("inventory.legend.ok")}{" "}
          <span className="legend stock-low" /> {t("inventory.legend.low")}{" "}
          <span className="legend stock-critical" /> {t("inventory.legend.critical")}
        </p>
      </section>

      <section className="card">
        <h3>{t("inventory.expiring", { days: data.expiring_days })}</h3>
        {data.expiring.length === 0 ? <p className="hint">{t("inventory.noExpiring")}</p> : (
          <table className="table">
            <thead><tr><th>{t("lab.barcode")}</th><th>{t("inventory.type")}</th><th>{t("inventory.product")}</th><th>{t("inventory.expires")}</th></tr></thead>
            <tbody>
              {data.expiring.map((u) => (
                <tr key={u.id}>
                  <td dir="ltr">{u.barcode}</td>
                  <td dir="ltr">{u.blood_type}</td>
                  <td>{t(`product.${u.product}`)}</td>
                  <td><span dir="ltr">{u.expires}</span> <span className="warn-text">({t("inventory.hoursLeft", { n: u.hours_left })})</span></td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
        <p className="hint">{t("inventory.expiringHint")}</p>
      </section>
    </>
  );
}
