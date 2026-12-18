import logo from "../assets/logo.png";

/** The platform logo (a blood drop with a heart and a pulse line). `beat` adds the heartbeat animation. */
export default function Logo({ size = 40, beat = false, className = "" }) {
  return (
    <img
      src={logo}
      alt="Qatra Dam"
      width={Math.round(size * 0.775)}
      height={size}
      className={`logo ${beat ? "logo-beat" : ""} ${className}`}
    />
  );
}
