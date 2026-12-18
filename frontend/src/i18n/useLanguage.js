import { createContext, useContext } from "react";

/** The current language and t(); filled by <LanguageProvider>. */
export const LanguageContext = createContext(null);

export const useLanguage = () => useContext(LanguageContext);
