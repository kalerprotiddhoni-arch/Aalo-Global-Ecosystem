# STEP 06 — ROLE AND PERMISSION MATRIX

| Role | Allowed Actions | Denied Actions (`403`/`422`/`302`) | Verified |
| --- | --- | --- | --- |
| Visitor | Browse `/marketplace`, `/m/{slug}`, `/m/{slug}/p/{id}`, `GET /api/v1/marketplace/products` | `/orders` (`302`), `POST /api/v1/marketplace/stores` (`401`) | PASS |
| Buyer (Normal User) | Place orders, cancel own pending orders, view `/orders`, submit verified reviews | Self-purchase own item (`422`), view other's order (`403`), Seller Dashboard (`403`), ship order (`403`) | PASS |
| Seller (Store Owner) | Create store, link owned Business Page, add/update products, manage incoming orders, view Seller Dashboard, archive/restore store | Purchase own product (`422`), link unowned Business Page (`403`) | PASS |
| Non-Buyer Stranger | Browse public items | Submit product review (`403`), view others' orders (`403`) | PASS |
