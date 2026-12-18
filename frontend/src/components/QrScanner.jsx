import jsQR from "jsqr";
import { useEffect, useRef, useState } from "react";
import { useLanguage } from "../i18n/useLanguage";

/** Reads a QR code with the device camera (the donor's appointment QR, or a bag label) and returns its text. */
export default function QrScanner({ onResult, onClose }) {
  const { t } = useLanguage();
  const video = useRef(null);
  const canvas = useRef(null);
  const [error, setError] = useState("");

  useEffect(() => {
    let stream;
    let frame;
    let done = false;

    function scan() {
      const v = video.current;
      if (done || !v) return;
      if (v.readyState === v.HAVE_ENOUGH_DATA) {
        const c = canvas.current;
        c.width = v.videoWidth;
        c.height = v.videoHeight;
        const ctx = c.getContext("2d", { willReadFrequently: true });
        ctx.drawImage(v, 0, 0, c.width, c.height);
        const code = jsQR(ctx.getImageData(0, 0, c.width, c.height).data, c.width, c.height);
        if (code?.data) {
          done = true;
          onResult(code.data);
          return;
        }
      }
      frame = requestAnimationFrame(scan);
    }

    navigator.mediaDevices
      ?.getUserMedia({ video: { facingMode: "environment" } })
      .then((s) => {
        stream = s;
        video.current.srcObject = s;
        video.current.play();
        frame = requestAnimationFrame(scan);
      })
      .catch(() => setError(t("scanner.noCamera")));

    return () => {
      done = true;
      cancelAnimationFrame(frame);
      stream?.getTracks().forEach((track) => track.stop());
    };
  }, [onResult, t]);

  return (
    <div className="modal" onClick={onClose}>
      <div className="modal-box" onClick={(e) => e.stopPropagation()}>
        <h3>{t("scanner.title")}</h3>
        {error ? <p className="error">{error}</p> : <video ref={video} className="scanner-video" muted playsInline />}
        <canvas ref={canvas} hidden />
        <button type="button" className="secondary" onClick={onClose}>{t("common.close")}</button>
      </div>
    </div>
  );
}
