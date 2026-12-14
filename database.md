# Database Schema (`bpr-ad-qr`)

Skema relasional inti untuk aplikasi kios slip transaksi QR PT. BPR Agra Dhana (MySQL 8.4 di _production_, SQLite `:memory:` di _automated test_).

- **Timezone:** `Asia/Jakarta` (`+07:00` WIB)
- **Portabilitas Enum:** `termination_reason` dan `transaction_type` disimpan sebagai `varchar` dengan SQL `CHECK` constraint agar kompatibel di MySQL 8.4 maupun SQLite.
- **Append-Only Logs:** `transaction_logs` dan `activity_logs` tidak memiliki `updated_at` dan diblokir dari operasi `UPDATE`/`DELETE` di lapisan Eloquent.

```dbml
enum termination_reason {
  remote_admin
  kiosk_exit_modal
  expired
  system
}

enum transaction_type {
  deposit
  withdrawal
}

Table roles [headercolor: #175e7a] {
  id bigint [pk, increment, not null]
  code varchar(50) [not null, unique, note: 'super_admin, admin, lobby_device']
  name varchar(100) [not null]
  description varchar(255)
  created_at timestamp [not null, default: `CURRENT_TIMESTAMP`]
  updated_at timestamp [not null, default: `CURRENT_TIMESTAMP`]
}

Table users [headercolor: #175e7a] {
  id bigint [pk, increment, not null]
  role_id bigint [not null]
  name varchar(255) [not null, note: 'Kept at varchar(255) for Laravel ProfileValidationRules compatibility']
  email varchar(255) [not null, unique]
  email_verified_at timestamp
  password varchar(255) [not null]
  two_factor_secret text
  two_factor_recovery_codes text
  two_factor_confirmed_at timestamp
  remember_token varchar(100)
  is_active boolean [not null, default: true]
  must_change_password boolean [not null, default: false]
  password_changed_at timestamp
  last_login_ip varchar(45)
  last_login_at timestamp
  created_by bigint
  created_at timestamp [not null, default: `CURRENT_TIMESTAMP`]
  updated_at timestamp [not null, default: `CURRENT_TIMESTAMP`]
  deleted_at timestamp

  indexes {
    (role_id, is_active) [name: 'idx_users_role_active']
  }
}

Table activity_logs [headercolor: #555555] {
  id bigint [pk, increment, not null]
  actor_user_id bigint
  actor_role_id bigint [note: 'NULL when action is performed by system']
  lobby_device_id bigint
  action varchar(100) [not null]
  target_type varchar(100)
  target_id varchar(100)
  ip_address varchar(45)
  user_agent varchar(512)
  metadata json
  created_at timestamp [not null, default: `CURRENT_TIMESTAMP`]

  indexes {
    (actor_user_id, created_at) [name: 'idx_activity_logs_actor_created']
    (action, created_at) [name: 'idx_activity_logs_action_created']
    (target_type, target_id) [name: 'idx_activity_logs_target']
  }
}

Table transaction_logs [headercolor: #8b5a2b] {
  id bigint [pk, increment, not null]
  idempotency_key varchar(64) [not null, unique]
  lobby_device_id bigint [not null]
  lobby_session_id bigint
  account_owner_name varchar(150)
  initiator_phone_number varchar(50) [not null]
  cif varchar(50) [not null]
  transaction_type transaction_type [not null, note: 'Stored as varchar(30) with CHECK constraint']
  transaction_date date [not null]
  account_number varchar(50) [not null]
  account_type varchar(100) [not null]
  source_of_funds varchar(150)
  amount decimal(18,2) [not null, note: 'Enforced with CHECK (amount > 0)']
  remarks varchar(500)
  created_at timestamp [not null, default: `CURRENT_TIMESTAMP`]

  indexes {
    (cif, transaction_date) [name: 'idx_tx_logs_cif_date']
    (lobby_device_id, transaction_date) [name: 'idx_tx_logs_device_date']
  }
}

Table customer_pins [headercolor: #2e8b57] {
  id bigint [pk, increment, not null]
  cif varchar(50) [not null, unique]
  pin_hash varchar(255)
  temp_pin_hash varchar(255)
  must_change_pin boolean [not null, default: true]
  failed_attempts "tinyint unsigned" [not null, default: 0]
  locked_until timestamp
  pin_changed_at timestamp
  last_reset_by bigint
  last_reset_at timestamp
  created_at timestamp [not null, default: `CURRENT_TIMESTAMP`]
  updated_at timestamp [not null, default: `CURRENT_TIMESTAMP`]
}

Table token_cifs [headercolor: #2e8b57] {
  id bigint [pk, increment, not null]
  code varchar(12) [not null]
  customer_cif varchar(50) [not null]
  created_by bigint
  created_at timestamp [not null, default: `CURRENT_TIMESTAMP`]
}

Table lobby_device_sessions [headercolor: #247ba0] {
  id bigint [pk, increment, not null]
  lobby_device_id bigint [not null]
  user_id bigint [not null]
  session_id varchar(255) [not null, unique]
  ip_address varchar(45) [not null]
  user_agent varchar(512)
  started_at timestamp [not null, default: `CURRENT_TIMESTAMP`]
  last_activity_at timestamp
  ended_at timestamp
  termination_reason termination_reason [note: 'Stored as varchar(50) with CHECK constraint']
  terminated_by bigint

  indexes {
    (lobby_device_id, ended_at) [name: 'idx_lobby_sessions_device_ended']
  }
}

Table lobby_devices [headercolor: #247ba0] {
  id bigint [pk, increment, not null]
  user_id bigint [not null, unique]
  device_code varchar(50) [not null, unique]
  device_name varchar(150) [not null]
  location varchar(150)
  is_active boolean [not null, default: true]
  active_session_id varchar(255) [unique, note: 'Unlinked unique session_id to avoid circular FK']
  last_ip_address varchar(45)
  last_seen_at timestamp
  created_by bigint
  created_at timestamp [not null, default: `CURRENT_TIMESTAMP`]
  updated_at timestamp [not null, default: `CURRENT_TIMESTAMP`]
  deleted_at timestamp
}

Table settings [headercolor: #175e7a] {
  id "tinyint unsigned" [pk, not null, default: 1, note: 'Single row enforced with CHECK (id = 1)']
  max_lobby_devices "int unsigned" [not null, default: 1]
  kiosk_idle_timeout_seconds "int unsigned" [not null, default: 120]
  pin_max_failed_attempts "tinyint unsigned" [not null, default: 3]
  pin_lockout_minutes "tinyint unsigned" [not null, default: 15]
  updated_by bigint
  updated_at timestamp [not null, default: `CURRENT_TIMESTAMP`]
}

Ref fk_users_role_id_roles {
  users.role_id > roles.id [delete: restrict, update: no action]
}

Ref fk_users_created_by_users {
  users.created_by > users.id [delete: set null, update: no action]
}

Ref fk_settings_updated_by_users {
  settings.updated_by > users.id [delete: set null, update: no action]
}

Ref fk_lobby_devices_user_id_users {
  lobby_devices.user_id - users.id [delete: restrict, update: no action]
}

Ref fk_lobby_devices_created_by_users {
  lobby_devices.created_by > users.id [delete: set null, update: no action]
}

Ref fk_lobby_device_sessions_lobby_device_id_lobby_devices {
  lobby_device_sessions.lobby_device_id > lobby_devices.id [delete: cascade, update: no action]
}

Ref fk_lobby_device_sessions_user_id_users {
  lobby_device_sessions.user_id > users.id [delete: restrict, update: no action]
}

Ref fk_lobby_device_sessions_terminated_by_users {
  lobby_device_sessions.terminated_by > users.id [delete: set null, update: no action]
}

Ref fk_customer_pins_last_reset_by_users {
  customer_pins.last_reset_by > users.id [delete: set null, update: no action]
}

Ref fk_transaction_logs_lobby_device_id_lobby_devices {
  transaction_logs.lobby_device_id > lobby_devices.id [delete: restrict, update: no action]
}

Ref fk_transaction_logs_lobby_session_id_lobby_device_sessions {
  transaction_logs.lobby_session_id > lobby_device_sessions.id [delete: set null, update: no action]
}

Ref fk_activity_logs_actor_user_id_users {
  activity_logs.actor_user_id > users.id [delete: set null, update: no action]
}

Ref fk_activity_logs_actor_role_id_roles {
  activity_logs.actor_role_id > roles.id [delete: set null, update: no action]
}

Ref fk_activity_logs_lobby_device_id_lobby_devices {
  activity_logs.lobby_device_id > lobby_devices.id [delete: set null, update: no action]
}

Ref fk_token_cifs_customer_cif_customers {
  token_cifs.customer_cif > customers.cif [delete: restrict, update: no action]
}
```
