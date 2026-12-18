import { useState } from "react";
import api from "../api";
import { AuthContext } from "./useAuth";

function stored() {
  try {
    return JSON.parse(localStorage.getItem("qd_user"));
  } catch {
    return null;
  }
}

export function AuthProvider({ children }) {
  const [user, setUser] = useState(stored);
  const [setupRequired, setSetupRequired] = useState(() => localStorage.getItem("qd_setup") === "1");

  function saveSession({ token, user: profile, setup_required = false }) {
    localStorage.setItem("qd_token", token);
    localStorage.setItem("qd_user", JSON.stringify(profile));
    localStorage.setItem("qd_setup", setup_required ? "1" : "0");
    setUser(profile);
    setSetupRequired(setup_required);
  }

  async function logout() {
    try {
      // stop this device from receiving the user's notifications, then end the session
      const pushToken = localStorage.getItem("qd_push_token");
      if (pushToken) await api.delete("/devices", { data: { token: pushToken } }).catch(() => {});
      await api.post(user?.type === "donor" ? "/donor/logout" : "/auth/staff/logout");
    } finally {
      ["qd_token", "qd_user", "qd_setup", "qd_push_token"].forEach((k) => localStorage.removeItem(k));
      setUser(null);
      setSetupRequired(false);
    }
  }

  return (
    <AuthContext.Provider value={{ user, setupRequired, saveSession, logout }}>{children}</AuthContext.Provider>
  );
}

