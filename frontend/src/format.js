/** Numbers and dates always use English digits without separators (245655), in both languages and any browser locale. */
export const formatNumber = (n) => Number(n).toLocaleString("en-US", { useGrouping: false });

/** Short day label: names in the page language, digits always English. */
export const formatDay = (date, lang) =>
  date.toLocaleDateString(lang === "ar" ? "ar-SY-u-nu-latn" : "en-GB", { weekday: "short", day: "numeric", month: "short" });
