from datetime import datetime
from decimal import Decimal
from typing import Literal
from pydantic import BaseModel, Field, field_validator


class PaymentCreate(BaseModel):
    loan_id: int = Field(..., gt=0)
    schedule_id: int | None = Field(default=None, gt=0)
    amount_paid: Decimal = Field(..., gt=0)
    payment_method: Literal["CASH", "TRANSFER", "CARD", "OTHER"] = "CASH"
    notes: str | None = Field(default=None, max_length=255)

    @field_validator("payment_method", mode="before")
    @classmethod
    def _normalize_method(cls, v):
        if v is None or str(v).strip() == "":
            return "CASH"
        return str(v).strip().upper()


class PaymentOut(BaseModel):
    id: int
    loan_id: int
    schedule_id: int | None
    user_id: int
    amount_paid: Decimal
    paid_at: datetime
    payment_method: str | None
    notes: str | None

    class Config:
        from_attributes = True


class TicketOut(BaseModel):
    id: int
    ticket_number: str
    payment_id: int
    generated_by: str
    created_at: datetime
    pdf_url: str | None = None

    class Config:
        from_attributes = True


class PaymentWithTicketOut(BaseModel):
    payment: PaymentOut
    ticket: TicketOut
    applied: list[dict] = []


class PaymentListItem(BaseModel):
    id: int
    payment_number: int = 1
    loan_id: int
    client_id: int
    cycle_number: int
    schedule_id: int | None
    amount_paid: Decimal
    payment_method: str = "CASH"
    notes: str | None = None
    collector_username: str | None = None
    paid_at: datetime
    ticket_number: str
    pdf_url: str

    class Config:
        from_attributes = True
