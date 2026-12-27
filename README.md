# SIRKULA Backend API (Laravel)

Backend REST API v1 dan orkestrasi AI Agent untuk pengelolaan stok bank sampah, data pengepul, pencocokan nilai bersih deterministik, alur penawaran & persetujuan, serta konfirmasi transaksi atomik.

## Menjalankan Secara Lokal

```powershell
cd backend
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve --port=8000
```

Akun demo simulasi (`DemoSimulationSeeder`):
- Email: `manager@sirkula.test`
- Password: `password`
- Bank: `Bank Sampah Sirkula Demo` (`Denpasar Selatan`)

Data simulasi awal:
- Material: `PET`, `Kardus`
- Stok PET bersih: `150 kg` (`Gudang A`), Kardus kering: `80 kg` (`Gudang B`)
- Pengepul A (`4.000/kg`, angkut `100.000` => bersih `500.000`)
- Pengepul B (`4.300/kg`, angkut `250.000` => bersih `395.000`)
- Pengepul C (`3.800/kg`, angkut `50.000` => bersih `520.000`, terbaik)
- Pengepul D (`4.500/kg`, angkut `50.000`, minimum `200 kg` => tidak lolos untuk 150 kg)

## Konfigurasi LLM Agent

Secara default `.env` menggunakan `SIRKULA_LLM_PROVIDER=deterministic` sehingga seluruh alur tool Agent (`get_inventory`, `search_buyers`, `get_buyer_requirements`, `calculate_net_value`, `create_offer_draft`, `request_approval`, `record_approved_offer`) berjalan penuh tanpa membutuhkan API key eksternal. Untuk memakai penyedia eksternal, isi `SIRKULA_LLM_PROVIDER` (`openai` atau `gemini`), `SIRKULA_LLM_API_KEY`, dan `SIRKULA_LLM_MODEL` di `.env`.

## Kontrak Respons API (`/api/v1`)

- Item tunggal: `{ "data": { ... } }`
- Daftar terpaginasi: `{ "data": [ ... ], "meta": { "page": 1, "per_page": 15, "total": 10 } }`
- Error validasi/konflik: `{ "message": "...", "errors": { "field": ["..."] } }`
- Status kode: `200`, `201`, `202` (agent run), `401`, `403` (lintas bank), `404`, `409` (konflik stok/versi/idempotensi), `422`.

## Pengujian Otomatis

```powershell
cd backend
php artisan test
```
