# SIRKULA (Circular Economy Coordination Agent)

Backend REST API dan AI Agent berbasis Laravel untuk membantu pengelola bank sampah mencatat stok material daur ulang, membandingkan penawaran pengepul berdasarkan nilai bersih deterministik, menyiapkan draft penawaran dengan persetujuan manusia (human-in-the-loop), serta mencatat konfirmasi transaksi secara atomik.

## Fitur Utama

- **Autentikasi & Isolasi Bank Sampah**: Login/logout berbasis Laravel Sanctum (`/api/v1/auth/*`) dengan pembatasan akses data per `bank_id`.
- **Inventaris & Penyesuaian Stok**: Pencatatan batch stok material (`PET`, `Kardus`, dll.), kualitas, lokasi gudang, riwayat mutasi (`stock_movements`), dan penyesuaian stok atomik dengan validasi anti-negatif.
- **Database Pengepul & Penawaran Beli**: Pengelolaan profil pengepul (`buyers`) dan syarat beli (`buyer_offers`: harga/kg, `min_kg`, `max_kg`, `transport_cost`, sumber data, serta timestamp pembaruan).
- **Matching Nilai Bersih Deterministik**: Menghitung `gross`, total biaya, dan `net` di backend (`POST /api/v1/matches`). Jika `transport_cost` kosong, status ditandai `incomplete` (`data_complete: false`, `net: null`) tanpa menganggap biaya angkut nol.
- **Siklus Penawaran & Transaksi Idempoten**: Alur status `draft -> pending_approval -> approved -> sent_manual -> completed`. Perubahan syarat komersial setelah approval menaikkan `version` dan mewajibkan persetujuan ulang. Konfirmasi transaksi (`POST /api/v1/sales-offers/{id}/confirm`) memvalidasi ulang stok dengan row locking dan `idempotency_key`.
- **AI Agent dengan Tool Calling & Human-in-the-Loop**:
  - Mendukung mode `deterministic` (tanpa API key) serta penyedia eksternal `openai` dan `gemini` dalam mode `workflow` maupun `hybrid` tool-calling loop.
  - Parsing intent bahasa Indonesia (`POST /api/v1/agent/parse-intent`), termasuk alur tambah stok langsung ke draft penawaran (`add_stock_batch` -> `search_buyers` -> `create_offer_draft` -> `request_approval`).
  - Tanya-jawab lanjutan berbasis hasil run (`POST /api/v1/agent/runs/{id}/ask`), klarifikasi multi-turn (`POST /api/v1/agent/runs/{id}/input`), analisis balasan pengepul (`buyer-reply` dan `apply-buyer-reply`), usulan material dari foto (`POST /api/v1/stocks/photo-suggestion`), insight proaktif (`GET /api/v1/dashboard/insights`), dan stream progres SSE (`GET /api/v1/agent/runs/{id}/stream`).

## Struktur Direktori

```text
backend/
├── app/
│   ├── Console/Commands/        # Evaluasi Agent (php artisan sirkula:eval)
│   ├── Http/Controllers/Api/V1/ # Endpoint REST API v1
│   ├── Models/                  # Eloquent models
│   └── Services/                # Logika bisnis & AI Agent services
├── config/sirkula.php           # Konfigurasi mode simulasi & provider AI
├── database/
│   ├── migrations/              # Skema tabel inti, operasional, dan agent
│   └── seeders/                 # DemoSimulationSeeder
├── routes/api.php               # Definisi rute /api/v1
└── tests/
    ├── Feature/                 # Suite pengujian API, matching, transaksi, & AI
    └── eval/instructions.jsonl  # Dataset skenario evaluasi Agent
```

## Menjalankan Secara Lokal

Prasyarat: PHP 8.2+, Composer, dan ekstensi `pdo_sqlite` (atau PostgreSQL/MySQL).

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve --port=8000
```

Pada Windows PowerShell, ganti `cp` dengan `copy .env.example .env`.

### Akun & Data Simulasi Bawaan

`DemoSimulationSeeder` menyiapkan satu bank sampah simulasi beserta data contoh (berlabel simulasi):

- **Email**: `manager@sirkula.test`
- **Password**: `password`
- **Stok Awal**: `PET` bersih `150 kg` (`Gudang A`), `Kardus` kering `80 kg` (`Gudang B`)
- **Pengepul Simulasi (PET)**:
  - `Pengepul A`: Rp 4.000/kg, biaya angkut Rp 100.000 (bersih Rp 500.000)
  - `Pengepul B`: Rp 4.300/kg, biaya angkut Rp 250.000 (bersih Rp 395.000)
  - `Pengepul C`: Rp 3.800/kg, biaya angkut Rp 50.000 (bersih Rp 520.000, opsi terbaik)
  - `Pengepul D`: Rp 4.500/kg, minimum pembelian `200 kg` (tidak lolos untuk 150 kg)

## Konfigurasi AI (Opsional)

Secara default `backend/.env` menggunakan `SIRKULA_LLM_PROVIDER=deterministic` sehingga seluruh alur tool Agent berjalan secara lokal tanpa API key eksternal. Untuk mengaktifkan penyedia LLM eksternal, atur variabel berikut di `backend/.env`:

```env
SIRKULA_LLM_PROVIDER=gemini   # deterministic | gemini | openai
SIRKULA_LLM_API_KEY=
SIRKULA_LLM_MODEL=gemini-2.5-flash
SIRKULA_LLM_VISION_MODEL=gemini-2.5-flash
SIRKULA_AI_INTENT_ENABLED=true
SIRKULA_AI_DRAFT_ENABLED=true
SIRKULA_AI_MODE=workflow      # workflow | hybrid
```

## Ringkasan Endpoint `/api/v1`

| Kategori | Endpoint |
|---|---|
| Auth & Profil | `POST /auth/login`, `POST /auth/logout`, `GET /me` |
| Dashboard & Material | `GET /dashboard`, `GET /dashboard/insights`, `GET /materials` |
| Inventaris | `GET, POST /stocks`, `GET, PATCH /stocks/{id}`, `POST /stocks/{id}/adjustments`, `POST /stocks/photo-suggestion` |
| Pengepul | `GET, POST /buyers`, `GET, PATCH /buyers/{id}`, `GET, POST /buyers/{id}/offers`, `PATCH /buyer-offers/{id}` |
| Matching | `POST /matches` |
| AI Agent | `POST /agent/parse-intent`, `GET, POST /agent/runs`, `GET /agent/runs/{id}`, `GET /agent/runs/{id}/stream`, `POST /agent/runs/{id}/input`, `POST /agent/runs/{id}/ask`, `POST /agent/runs/{id}/buyer-reply` |
| Penawaran & Approval | `GET, POST /sales-offers`, `GET, PATCH /sales-offers/{id}`, `POST /sales-offers/{id}/request-approval`, `POST /sales-offers/{id}/approve`, `POST /sales-offers/{id}/reject`, `POST /sales-offers/{id}/mark-sent`, `POST /sales-offers/{id}/apply-buyer-reply`, `POST /sales-offers/{id}/confirm` |
| Transaksi | `GET /transactions` |

## Pengujian & Evaluasi

```bash
cd backend
php artisan test
php artisan sirkula:eval
```
