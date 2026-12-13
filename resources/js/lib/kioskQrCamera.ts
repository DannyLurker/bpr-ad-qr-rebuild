export const CAMERA_INSTRUCTION_COPY = 'Arahkan QR ke area pemindai';
export const CAMERA_READY_COPY = 'Pemindai siap · data tetap terlindungi';
export const CAMERA_STARTING_COPY = 'Menyiapkan kamera…';
export const CAMERA_DETECTED_COPY = 'Kode QR terdeteksi.';
export const CAMERA_DENIED_COPY =
    'Kamera tidak dapat diakses. Gunakan kolom kode QR manual atau hubungi petugas.';
export const CAMERA_UNSUPPORTED_COPY =
    'Perangkat ini tidak mendukung pemindaian kamera. Gunakan kolom kode QR manual.';

export interface QrCameraEnvironment {
    mediaDevices?: {
        getUserMedia?: unknown;
    } | null;
    isSecureContext?: boolean;
}

/**
 * The kiosk camera needs getUserMedia on a secure origin. The manual code field
 * remains the fallback when either condition is missing.
 */
export function isQrCameraSupported(environment: QrCameraEnvironment): boolean {
    return (
        typeof environment.mediaDevices?.getUserMedia === 'function' &&
        environment.isSecureContext !== false
    );
}
