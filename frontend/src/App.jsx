import { BrowserRouter, Navigate, Route, Routes } from "react-router-dom";
import { AuthProvider } from "./auth/AuthContext";
import { useAuth } from "./auth/useAuth";
import { LanguageProvider } from "./i18n/LanguageContext";
import Home from "./pages/Home";
import ForgotPassword from "./pages/ForgotPassword";
import InstitutionRegister from "./pages/InstitutionRegister";
import Login from "./pages/Login";
import Register from "./pages/Register";
import ResetPassword from "./pages/ResetPassword";
import StaffSetup from "./pages/StaffSetup";

/** Signed-in users only; staff who have not finished the first-login setup are kept on /setup. */
function Protected({ children }) {
  const { user, setupRequired } = useAuth();
  if (!user) return <Navigate to="/login" replace />;
  if (setupRequired) return <Navigate to="/setup" replace />;
  return children;
}

function SetupOnly() {
  const { user, setupRequired } = useAuth();
  if (!user) return <Navigate to="/login" replace />;
  return setupRequired ? <StaffSetup /> : <Navigate to="/" replace />;
}

export default function App() {
  return (
    <LanguageProvider>
      <AuthProvider>
        <BrowserRouter>
          <Routes>
            <Route path="/login" element={<Login />} />
            <Route path="/register" element={<Register />} />
            <Route path="/forgot-password" element={<ForgotPassword />} />
            <Route path="/reset-password" element={<ResetPassword />} />
            <Route path="/register-institution" element={<InstitutionRegister />} />
            <Route path="/setup" element={<SetupOnly />} />
            <Route path="/" element={<Protected><Home /></Protected>} />
            <Route path="/book" element={<Protected><Home page="book" /></Protected>} />
            <Route path="/health" element={<Protected><Home page="health" /></Protected>} />
            <Route path="/rewards" element={<Protected><Home page="rewards" /></Protected>} />
            <Route path="/settings" element={<Protected><Home page="settings" /></Protected>} />
            <Route path="*" element={<Navigate to="/" replace />} />
          </Routes>
        </BrowserRouter>
      </AuthProvider>
    </LanguageProvider>
  );
}
