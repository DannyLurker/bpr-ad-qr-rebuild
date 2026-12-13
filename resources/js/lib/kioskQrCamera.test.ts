import { describe, expect, it } from 'vite-plus/test';
import {
    CAMERA_DENIED_COPY,
    CAMERA_DETECTED_COPY,
    CAMERA_INSTRUCTION_COPY,
    CAMERA_READY_COPY,
    CAMERA_STARTING_COPY,
    CAMERA_UNSUPPORTED_COPY,
    isQrCameraSupported,
} from '@/lib/kioskQrCamera';

describe('kiosk QR camera support', () => {
    it('requires getUserMedia and a secure origin', () => {
        expect(isQrCameraSupported({})).toBe(false);
        expect(isQrCameraSupported({ mediaDevices: {} })).toBe(false);
        expect(
            isQrCameraSupported({
                mediaDevices: { getUserMedia: () => null },
                isSecureContext: false,
            }),
        ).toBe(false);
        expect(
            isQrCameraSupported({
                mediaDevices: { getUserMedia: () => null },
                isSecureContext: true,
            }),
        ).toBe(true);
        expect(
            isQrCameraSupported({
                mediaDevices: { getUserMedia: () => null },
            }),
        ).toBe(true);
    });

    it('pins the camera viewport and fallback copy', () => {
        expect(CAMERA_INSTRUCTION_COPY).toBe('Arahkan QR ke area pemindai');
        expect(CAMERA_READY_COPY).toBe(
            'Pemindai siap · data tetap terlindungi',
        );
        expect(CAMERA_STARTING_COPY).toBe('Menyiapkan kamera…');
        expect(CAMERA_DETECTED_COPY).toBe('Kode QR terdeteksi.');
        expect(CAMERA_DENIED_COPY).toBe(
            'Kamera tidak dapat diakses. Gunakan kolom kode QR manual atau hubungi petugas.',
        );
        expect(CAMERA_UNSUPPORTED_COPY).toBe(
            'Perangkat ini tidak mendukung pemindaian kamera. Gunakan kolom kode QR manual.',
        );
    });
});
