/** The health questions before a donation (normal booking and emergency call). The pregnancy one is for women only. */
export const QUESTIONS = ["feeling_well", "weight_over_50kg", "recent_illness_14d", "tattoo_or_piercing_6m", "travel_malaria_area_12m", "chronic_disease", "pregnant_or_breastfeeding", "medications"];

export const questionsFor = (gender) => QUESTIONS.filter((q) => q !== "pregnant_or_breastfeeding" || gender === "Female");
