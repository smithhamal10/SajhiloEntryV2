SAJHILOENTRY — INSTALLATION GUIDE
=================================

WHAT IS INCLUDED
- Responsive animated PHP website with landing page and dashboard.
- Registration, email OTP verification, login, password visibility toggle.
- Forgot-password OTP and reset workflow.
- NPR 5,000 manual payment submission with eSewa/bank instructions and receipt upload.
- Admin payment notifications, receipt review, approval/rejection and revenue totals.
- PDF text extraction using smalot/pdfparser.
- ASYCUDA XML generation using the included converter and supplied XML template.
- Per-user conversion history and protected XML downloads.

IMPORTANT ABOUT PAYMENTS
This version uses manual payment verification. It does NOT automatically connect to the eSewa payment gateway.
The admin checks the uploaded receipt/reference and approves or rejects it.
Update your real eSewa QR, eSewa ID, bank name and account details in config.php.
Do not share bank credentials or online banking passwords with this website. Bank transfer details are only displayed to customers.

INSTALL ON XAMPP
1. Extract the SajhiloEntry folder into:
   C:\xampp\htdocs\SajhiloEntry
   (or your active XAMPP htdocs directory)
2. Start Apache and MySQL.
3. Open phpMyAdmin and import database.sql.
4. Copy config.example.php to config.php.
5. Edit config.php:
   - DB name/user/password
   - base_url (for example http://localhost/SajhiloEntry)
   - admin_email
   - SMTP/from email settings
   - eSewa QR path, eSewa ID and bank account details
6. Open a terminal in the project folder and run:
   composer install
7. In php.ini enable these extensions, then restart Apache:
   extension=dom
   extension=fileinfo
   extension=mbstring
9. Register an account and verify email. PHP mail() may not work on a default XAMPP installation.
   Configure SMTP or use a mail transport library/server before relying on OTP delivery.
10. Set environment variable SAJHILO_SETUP_KEY to a long random secret.
   Visit setup-admin.php, enter the email of your registered account and setup key.
   Delete setup-admin.php immediately after the first admin has been promoted.
11. Sign in as admin and review payment notifications.

HOSTING
- Set the document root to the project folder.
- Use HTTPS.
- Keep config.php private and outside public version control.
- Ensure uploads/pdfs, uploads/xml, uploads/proofs are writable by PHP.
- Configure reliable SMTP for OTP, password reset and admin payment notifications.
- Schedule backups and apply security updates.

PDF / XML CONVERSION NOTES
- Current parser extracts selectable text from PDF files. Scanned/image-only PDFs require OCR; OCR is not included.
- Invoice layouts differ. The included converter supports the invoice layouts and extraction rules already developed for SajhiloEntry, not every PDF format in existence.
- The XML output uses templates/asycuda-template.xml and the included ASYCUDA converter. This template is the supplied sample XML structure, not a guarantee of acceptance by every customs office or ASYCUDA deployment.
- Always inspect exporter/importer, country, HS codes, quantities, rates, package counts, weights, totals and all customs fields before submission.
- XML well-formedness is checked; that is not the same as official ASYCUDA schema/business-rule validation.

SECURITY
- Use a strong unique admin password and setup key.
- Configure HTTPS in production.
- Restrict access to uploads and backups.
- This starter application should receive a security review and be tested on your actual hosting environment before accepting real customer payments or customs documents.
