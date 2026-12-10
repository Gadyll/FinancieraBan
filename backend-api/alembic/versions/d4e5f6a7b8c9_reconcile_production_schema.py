"""Reconcile production schema with SQLAlchemy models

Revision ID: d4e5f6a7b8c9
Revises: a1b2c3d4e5f6
Create Date: 2026-12-09

Idempotent migration that ensures both fresh deployments (running `alembic upgrade head`
from scratch) and already-provisioned databases converge to the exact same schema.
"""
from typing import Sequence, Union

from alembic import op
import sqlalchemy as sa
from sqlalchemy import inspect, text


revision: str = "d4e5f6a7b8c9"
down_revision: Union[str, Sequence[str], None] = "a1b2c3d4e5f6"
branch_labels: Union[str, Sequence[str], None] = None
depends_on: Union[str, Sequence[str], None] = None


def _constraint_or_index_names(insp, table_name: str) -> set[str]:
    names = {i["name"] for i in insp.get_indexes(table_name) if i.get("name")}
    names |= {u["name"] for u in insp.get_unique_constraints(table_name) if u.get("name")}
    return names


def upgrade() -> None:
    bind = op.get_bind()
    insp = inspect(bind)
    is_mysql = bind.dialect.name in ("mysql", "mariadb")
    tables = set(insp.get_table_names())

    # 1. users.user_number + unique index
    if "users" in tables:
        user_cols = {c["name"] for c in insp.get_columns("users")}
        if "user_number" not in user_cols:
            op.add_column("users", sa.Column("user_number", sa.Integer(), nullable=True))
            rows = bind.execute(text("SELECT id FROM users ORDER BY id ASC")).fetchall()
            for idx, (uid,) in enumerate(rows, start=1):
                bind.execute(
                    text("UPDATE users SET user_number = :num WHERE id = :uid"),
                    {"num": idx, "uid": uid},
                )
            op.alter_column("users", "user_number", existing_type=sa.Integer(), nullable=False)

        user_idx = _constraint_or_index_names(inspect(bind), "users")
        if "ix_users_user_number" not in user_idx:
            op.create_index("ix_users_user_number", "users", ["user_number"], unique=True)

    # 2. clients: marital_status, spouse_full_name, phone VARCHAR(10)
    if "clients" in tables:
        client_cols = {c["name"]: c for c in insp.get_columns("clients")}
        if "marital_status" not in client_cols:
            op.add_column("clients", sa.Column("marital_status", sa.String(length=30), nullable=True))
        if "spouse_full_name" not in client_cols:
            op.add_column("clients", sa.Column("spouse_full_name", sa.String(length=150), nullable=True))

        phone_col = client_cols.get("phone")
        if phone_col is not None and getattr(phone_col["type"], "length", None) != 10:
            op.alter_column(
                "clients",
                "phone",
                existing_type=sa.String(length=25),
                type_=sa.String(length=10),
                existing_nullable=True,
            )

    # 3. guarantors table + 1:1 unique constraint + phone VARCHAR(10)
    if "guarantors" not in tables:
        op.create_table(
            "guarantors",
            sa.Column("id", sa.Integer(), autoincrement=True, nullable=False),
            sa.Column("client_id", sa.Integer(), nullable=False),
            sa.Column("full_name", sa.String(length=150), nullable=False),
            sa.Column("address", sa.String(length=255), nullable=True),
            sa.Column("phone", sa.String(length=10), nullable=True),
            sa.Column("marital_status", sa.String(length=30), nullable=True),
            sa.Column("created_at", sa.DateTime(timezone=True), server_default=sa.text("now()"), nullable=False),
            sa.Column("updated_at", sa.DateTime(timezone=True), server_default=sa.text("now()"), nullable=False),
            sa.ForeignKeyConstraint(["client_id"], ["clients.id"], ondelete="CASCADE"),
            sa.PrimaryKeyConstraint("id"),
            sa.UniqueConstraint("client_id", name="uq_guarantors_client_id"),
        )
        op.create_index("ix_guarantors_client_id", "guarantors", ["client_id"], unique=False)
    else:
        g_cols = {c["name"]: c for c in insp.get_columns("guarantors")}
        g_phone = g_cols.get("phone")
        if g_phone is not None and getattr(g_phone["type"], "length", None) != 10:
            op.alter_column(
                "guarantors",
                "phone",
                existing_type=sa.String(length=25),
                type_=sa.String(length=10),
                existing_nullable=True,
            )
        g_idx = _constraint_or_index_names(inspect(bind), "guarantors")
        if "ix_guarantors_client_id" not in g_idx:
            op.create_index("ix_guarantors_client_id", "guarantors", ["client_id"], unique=False)
        if "uq_guarantors_client_id" not in g_idx:
            op.create_unique_constraint("uq_guarantors_client_id", "guarantors", ["client_id"])

    # 4. loans: interest_amount, interest_rate(9,4), frequency YEARLY, uq_loans_client_cycle
    if "loans" in tables:
        loan_cols = {c["name"]: c for c in insp.get_columns("loans")}
        if "interest_amount" not in loan_cols:
            op.add_column(
                "loans",
                sa.Column("interest_amount", sa.Numeric(12, 2), nullable=False, server_default="0.00"),
            )

        ir_col = loan_cols.get("interest_rate")
        if ir_col is not None:
            prec = getattr(ir_col["type"], "precision", None)
            scale = getattr(ir_col["type"], "scale", None)
            if (prec, scale) != (9, 4):
                op.alter_column(
                    "loans",
                    "interest_rate",
                    existing_type=sa.Numeric(5, 2),
                    type_=sa.Numeric(9, 4),
                    existing_nullable=False,
                    server_default="0.0000",
                )

        if is_mysql:
            bind.execute(
                text(
                    "ALTER TABLE loans MODIFY COLUMN frequency "
                    "ENUM('WEEKLY','BIWEEKLY','MONTHLY','YEARLY') NOT NULL"
                )
            )

        loan_idx = _constraint_or_index_names(inspect(bind), "loans")
        if "uq_loans_client_cycle" not in loan_idx:
            op.create_unique_constraint("uq_loans_client_cycle", "loans", ["client_id", "cycle_number"])

    # 5. loan_surcharges table
    if "loan_surcharges" not in tables:
        op.create_table(
            "loan_surcharges",
            sa.Column("id", sa.Integer(), autoincrement=True, nullable=False),
            sa.Column("loan_id", sa.Integer(), nullable=False),
            sa.Column("authorized_by", sa.Integer(), nullable=False),
            sa.Column("amount", sa.Numeric(12, 2), nullable=False),
            sa.Column("reason", sa.String(length=255), nullable=True),
            sa.Column("status", sa.String(length=20), nullable=False, server_default="PENDING"),
            sa.Column("payment_id", sa.Integer(), nullable=True),
            sa.Column("created_at", sa.DateTime(timezone=True), server_default=sa.text("now()"), nullable=False),
            sa.ForeignKeyConstraint(["loan_id"], ["loans.id"], ondelete="CASCADE"),
            sa.ForeignKeyConstraint(["authorized_by"], ["users.id"], ondelete="RESTRICT"),
            sa.ForeignKeyConstraint(["payment_id"], ["payments.id"], ondelete="SET NULL"),
            sa.PrimaryKeyConstraint("id"),
        )
        op.create_index("ix_loan_surcharges_loan_id", "loan_surcharges", ["loan_id"], unique=False)

    # 6. tickets: drop redundant duplicate unique constraint uq_ticket_number (ix_tickets_ticket_number is already unique)
    if "tickets" in tables:
        ticket_idx = _constraint_or_index_names(inspect(bind), "tickets")
        if "uq_ticket_number" in ticket_idx and "ix_tickets_ticket_number" in ticket_idx:
            op.drop_constraint("uq_ticket_number", "tickets", type_="unique")


def downgrade() -> None:
    bind = op.get_bind()
    insp = inspect(bind)
    tables = set(insp.get_table_names())

    if "loans" in tables and "uq_loans_client_cycle" in _constraint_or_index_names(insp, "loans"):
        op.drop_constraint("uq_loans_client_cycle", "loans", type_="unique")
    if "guarantors" in tables and "uq_guarantors_client_id" in _constraint_or_index_names(insp, "guarantors"):
        op.drop_constraint("uq_guarantors_client_id", "guarantors", type_="unique")
