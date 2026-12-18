import { useState } from "react";
import { useLanguage } from "../../i18n/useLanguage";
import DispenseTab from "./DispenseTab";
import StockTab from "./StockTab";
import TransfersTab from "./TransfersTab";

const TABS = ["stock", "dispense", "transfers"];

/** Inventory supervisor: stock against the thresholds, FEFO dispensing, shortages with service 2 and custody transfer. */
export default function InventoryHome() {
  const { t } = useLanguage();
  const [tab, setTab] = useState(() => {
    try {
      return localStorage.getItem("qd_inventory_tab") ?? "stock";
    } catch {
      return "stock";
    }
  });

  function open(name) {
    setTab(name);
    try {
      localStorage.setItem("qd_inventory_tab", name);
    } catch {
      // the remembered tab is only a convenience
    }
  }

  return (
    <>
      <div className="tabs">
        {TABS.map((name) => (
          <button key={name} className={tab === name ? "active" : ""} onClick={() => open(name)}>{t(`inventory.tab.${name}`)}</button>
        ))}
      </div>
      {tab === "stock" && <StockTab />}
      {tab === "dispense" && <DispenseTab />}
      {tab === "transfers" && <TransfersTab />}
    </>
  );
}
