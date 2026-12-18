/**
 * Readable name of an audit trail action: "unit.allocated" -> "Bag reserved for a patient", and the automatic
 * "<table>.<created|updated|deleted>" entries -> "Blood bag – changed". Unknown actions are shown as they are.
 */
export function auditLabel(t, action) {
  const known = t(`audit.action.${action}`);
  if (known !== `audit.action.${action}`) return known;
  const m = /^(\w+)\.(created|updated|deleted)$/.exec(action);
  if (m) {
    const entity = t(`audit.entity.${m[1]}`);
    if (entity !== `audit.entity.${m[1]}`) return `${entity} – ${t(`audit.verb.${m[2]}`)}`;
  }
  return action;
}
