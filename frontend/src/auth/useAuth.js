import { createContext, useContext } from "react";

/** The signed-in user and the session actions; filled by <AuthProvider>. */
export const AuthContext = createContext(null);

export const useAuth = () => useContext(AuthContext);
