import threading
import time
from collections import defaultdict, deque
from fastapi import HTTPException, Request, status


class SlidingWindowRateLimiter:
    """
    Rate limiter en memoria seguro para múltiples hilos (sliding window).
    Protege endpoints críticos de fuerza bruta y abuso de OTP sin requerir Redis externo.
    """

    def __init__(self, max_requests: int, window_seconds: int, scope: str = "default") -> None:
        self.max_requests = max_requests
        self.window_seconds = window_seconds
        self.scope = scope
        self._hits: dict[str, deque[float]] = defaultdict(deque)
        self._lock = threading.Lock()

    def check(self, key: str) -> None:
        now = time.monotonic()
        cutoff = now - self.window_seconds
        bucket_key = f"{self.scope}:{key}"

        with self._lock:
            q = self._hits[bucket_key]
            while q and q[0] <= cutoff:
                q.popleft()

            if len(q) >= self.max_requests:
                raise HTTPException(
                    status_code=status.HTTP_429_TOO_MANY_REQUESTS,
                    detail="Demasiados intentos en poco tiempo. Espera unos minutos antes de volver a intentar.",
                )
            q.append(now)

            # Limpieza oportunista si crece el mapa
            if len(self._hits) > 5000:
                stale = [k for k, v in self._hits.items() if not v or v[-1] <= cutoff]
                for k in stale:
                    self._hits.pop(k, None)

    def __call__(self, request: Request) -> None:
        client_ip = request.client.host if request.client else "unknown"
        self.check(client_ip)


login_rate_limiter = SlidingWindowRateLimiter(max_requests=12, window_seconds=300, scope="auth_login")
otp_verify_rate_limiter = SlidingWindowRateLimiter(max_requests=10, window_seconds=300, scope="auth_otp_verify")
otp_resend_rate_limiter = SlidingWindowRateLimiter(max_requests=5, window_seconds=300, scope="auth_otp_resend")
