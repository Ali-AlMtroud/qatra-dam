export const COUNTRY_CODE = "+963";

/** 0962321596 -> +963962321596 */
export const fullPhone = (number) => COUNTRY_CODE + number.replace(/\D/g, "").replace(/^0/, "");
