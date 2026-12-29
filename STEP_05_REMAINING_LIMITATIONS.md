# STEP 05 — REMAINING LIMITATIONS

1. **Remote Hosting Upload (`NOT TESTED` — Owner Action Later):** Per Project Owner instruction, the project will be uploaded to the hosting server by the owner later; remote Linux server execution is therefore `NOT TESTED` locally.
2. **External Mail/Push/WebSocket Daemons:** Core Step 01–05 features work with `QUEUE_CONNECTION=sync` and `MAIL_MAILER=log` on standard shared hosting; live SMTP/push delivery requires configuring external provider credentials in `.env`.
