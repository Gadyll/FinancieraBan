// Configuración de URL del Backend API para FinancieraBan.
// Definir EXPO_PUBLIC_API_URL en mobile-app/.env o en perfiles de EAS Build para producción.
const envUrl = process.env.EXPO_PUBLIC_API_URL?.trim().replace(/\/+$/, '');
const DEV_FALLBACK_URL = 'http://10.77.243.40:8000/api/v1';

export const API_BASE_URL = envUrl || (__DEV__ ? DEV_FALLBACK_URL : '');
