import { API_BASE_URL } from "../constants/config";
import AsyncStorage from "@react-native-async-storage/async-storage";

export interface UserMe {
  id: number;
  user_number?: number;
  username: string;
  email: string;
  role: string;
  is_active: boolean;
}

export interface GuarantorInfo {
  id?: number;
  full_name: string;
  phone?: string | null;
  address?: string | null;
  marital_status?: string | null;
}

export interface ClientItem {
  id: number;
  client_number: string;
  full_name: string;
  phone: string;
  address: string;
  marital_status: string;
  spouse_full_name?: string;
  birth_date?: string;
  occupation?: string;
  monthly_income?: number | string;
  guarantor?: GuarantorInfo | null;
  guarantor_full_name?: string | null;
  guarantor_phone?: string | null;
  guarantor_address?: string | null;
  guarantor_marital_status?: string | null;
}

export interface LoanItem {
  id: number;
  client_id: number;
  cycle_number: number;
  principal_amount: number | string;
  interest_rate: number | string;
  interest_amount: number | string;
  total_amount: number | string;
  payment_amount: number | string;
  frequency: string;
  payments_count: number;
  start_date: string;
  status: string;
}

export interface LoanSummary {
  loan_id: number;
  client_id: number;
  cycle_number: number;
  status: string;
  frequency: string;
  payments_count: number;
  total_amount: number | string;
  total_paid: number | string;
  remaining_balance: number | string;
  next_installment_number?: number;
  next_due_date?: string;
  next_amount_due?: number | string;
  next_status?: string;
  overdue_count: number;
}

export interface ClientDashboardLoan {
  loan: LoanItem;
  summary: LoanSummary;
}

export interface ClientDashboardData {
  client: ClientItem;
  loans: ClientDashboardLoan[];
}

export interface PaymentPayload {
  loan_id: number;
  amount_paid: number;
  payment_method: string;
  schedule_id?: number | null;
  notes?: string | null;
}

export interface PaymentResponse {
  payment: {
    id: number;
    loan_id: number;
    amount_paid: number | string;
    payment_method: string;
    paid_at: string;
    notes?: string | null;
  };
  ticket: {
    id?: number;
    ticket_number: string;
    pdf_url?: string | null;
  };
  applied?: Array<Record<string, unknown>>;
}

export interface LoginOtpRequired {
  otp_required: true;
  message: string;
  masked_email: string;
}

export interface LoginTokenResponse {
  otp_required: false;
  access_token: string;
  refresh_token: string;
  token_type: string;
}

const TOKEN_KEY = "@mybank_access_token";
const REFRESH_KEY = "@mybank_refresh_token";
const USER_KEY = "@mybank_user_data";

function ensureApiConfigured() {
  if (!API_BASE_URL) {
    throw new Error("URL del servidor no configurada (EXPO_PUBLIC_API_URL).");
  }
}

async function parseJsonSafe(response: Response): Promise<any> {
  const text = await response.text();
  if (!text) return {};
  try {
    return JSON.parse(text);
  } catch {
    return { detail: `Respuesta inesperada del servidor (HTTP ${response.status}).` };
  }
}

function extractErrorMessage(data: any, fallback: string): string {
  const detail = data?.detail ?? data?.error ?? data?.message;
  if (Array.isArray(detail)) {
    const msgs = detail.map((d: any) => d?.msg || String(d)).filter(Boolean);
    if (msgs.length > 0) return msgs.join(". ");
  }
  if (typeof detail === "string" && detail.trim().length > 0) {
    return detail.trim();
  }
  return fallback;
}

export async function saveAuthSession(
  token: string,
  user: UserMe,
  refreshToken?: string | null
) {
  await AsyncStorage.setItem(TOKEN_KEY, token);
  await AsyncStorage.setItem(USER_KEY, JSON.stringify(user));
  if (refreshToken) {
    await AsyncStorage.setItem(REFRESH_KEY, refreshToken);
  }
}

export async function getAuthToken(): Promise<string | null> {
  return await AsyncStorage.getItem(TOKEN_KEY);
}

export async function getRefreshToken(): Promise<string | null> {
  return await AsyncStorage.getItem(REFRESH_KEY);
}

export async function getSavedUser(): Promise<UserMe | null> {
  const data = await AsyncStorage.getItem(USER_KEY);
  if (!data) return null;
  try {
    return JSON.parse(data) as UserMe;
  } catch {
    return null;
  }
}

export async function clearAuthSession() {
  await AsyncStorage.multiRemove([TOKEN_KEY, REFRESH_KEY, USER_KEY]);
}

async function tryRefreshAccessToken(): Promise<string | null> {
  const refreshToken = await getRefreshToken();
  if (!refreshToken || !API_BASE_URL) return null;

  try {
    const resp = await fetch(`${API_BASE_URL}/auth/refresh`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ refresh_token: refreshToken }),
    });
    if (!resp.ok) return null;
    const data = await parseJsonSafe(resp);
    if (data?.access_token && data?.refresh_token) {
      await AsyncStorage.setItem(TOKEN_KEY, data.access_token);
      await AsyncStorage.setItem(REFRESH_KEY, data.refresh_token);
      return data.access_token as string;
    }
    return null;
  } catch {
    return null;
  }
}

async function authFetch(path: string, token: string, init: RequestInit = {}): Promise<Response> {
  ensureApiConfigured();
  const activeToken = (await getAuthToken()) || token;

  const makeReq = (bearer: string) =>
    fetch(`${API_BASE_URL}${path}`, {
      ...init,
      headers: {
        ...(init.headers || {}),
        Authorization: `Bearer ${bearer}`,
      },
    });

  let response = await makeReq(activeToken);
  if (response.status === 401) {
    const renewed = await tryRefreshAccessToken();
    if (renewed) {
      response = await makeReq(renewed);
    }
  }
  return response;
}

export async function loginApi(
  username: string,
  password: string,
  deviceId: string
): Promise<LoginOtpRequired | LoginTokenResponse> {
  ensureApiConfigured();
  const response = await fetch(`${API_BASE_URL}/auth/login`, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ username, password, device_id: deviceId }),
  });

  const data = await parseJsonSafe(response);
  if (!response.ok) {
    throw new Error(
      extractErrorMessage(data, "Credenciales inválidas. Revisa usuario y contraseña.")
    );
  }

  return data as LoginOtpRequired | LoginTokenResponse;
}

export async function verifyOtpApi(
  username: string,
  otpCode: string,
  deviceId: string
): Promise<{ access_token: string; refresh_token: string; token_type: string }> {
  ensureApiConfigured();
  const response = await fetch(`${API_BASE_URL}/auth/verify-otp`, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({
      username,
      otp_code: otpCode,
      device_id: deviceId,
    }),
  });

  const data = await parseJsonSafe(response);
  if (!response.ok) {
    throw new Error(extractErrorMessage(data, "Código incorrecto o expirado."));
  }

  return data;
}

export async function resendOtpApi(
  username: string,
  password: string,
  deviceId: string
): Promise<{ message: string; masked_email: string }> {
  ensureApiConfigured();
  const response = await fetch(`${API_BASE_URL}/auth/resend-otp`, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ username, password, device_id: deviceId }),
  });

  const data = await parseJsonSafe(response);
  if (!response.ok) {
    throw new Error(extractErrorMessage(data, "No se pudo reenviar el código."));
  }

  return data;
}

export async function getMeApi(token: string): Promise<UserMe> {
  const response = await authFetch("/auth/me", token);
  const data = await parseJsonSafe(response);
  if (!response.ok) {
    throw new Error(extractErrorMessage(data, "Sesión no válida."));
  }
  return data as UserMe;
}

export async function getMyClientsApi(token: string): Promise<ClientItem[]> {
  const response = await authFetch("/clients/my", token);
  const data = await parseJsonSafe(response);
  if (!response.ok) {
    throw new Error(extractErrorMessage(data, "No se pudieron cargar los clientes asignados."));
  }
  return data as ClientItem[];
}

export async function getClientDashboardApi(
  token: string,
  clientId: number
): Promise<ClientDashboardData> {
  const response = await authFetch(`/clients/${clientId}/dashboard`, token);
  const data = await parseJsonSafe(response);
  if (!response.ok) {
    throw new Error(extractErrorMessage(data, "No se pudo cargar el perfil del cliente."));
  }
  return data as ClientDashboardData;
}

export async function createPaymentApi(
  token: string,
  payload: PaymentPayload
): Promise<PaymentResponse> {
  const response = await authFetch("/payments", token, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(payload),
  });

  const data = await parseJsonSafe(response);
  if (!response.ok) {
    throw new Error(extractErrorMessage(data, "Error al registrar el pago."));
  }

  return data as PaymentResponse;
}
