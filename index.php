<?php require __DIR__.'/app/bootstrap.php'; page_header('PDF to ASYCUDA XML'); ?>
<section class="hero">
 <div class="hero-copy">
  <div class="eyebrow"><span class="pulse"></span> DOCUMENT WORKFLOW, SIMPLIFIED</div>
  <h1>Turn commercial invoices into <em>ASYCUDA XML.</em></h1>
  <p>Upload an invoice PDF, review extracted information, and generate an ASYCUDA XML file using your supplied declaration template.</p>
  <div class="hero-actions"><a class="btn primary" href="register.php">Create your account <span>↗</span></a><a class="btn ghost" href="#how">See how it works</a></div>
  <div class="trust-row"><span>✓ Secure account access</span><span>✓ XML template based</span><span>✓ Download history</span></div>
 </div>
 <div class="form-preview">
  <div class="preview-top"><span class="dot red"></span><span class="dot yellow"></span><span class="dot green"></span><small>ASYCUDA · DECLARATION PREVIEW</small></div>
  <div class="paper">
   <div class="paper-head"><b>EXPORT DECLARATION</b><span>BRJ03</span></div>
   <div class="paper-grid"><div>2 Exporter<br><strong>Exporter details</strong></div><div>1 Declaration<br><strong>Export</strong></div><div>8 Importer<br><strong>Importer details</strong></div><div>14 Declarant / Agent<br><strong>Customs reference</strong></div><div>31 Packages and description<br><strong>Goods information</strong></div><div>33 Commodity code<br><strong>HS / Tariff details</strong></div></div>
   <div class="paper-lines"></div>
  </div>
  <div class="floating-chip"><span class="chip-icon">↗</span><div><b>XML ready</b><small>Structured output</small></div></div>
 </div>
</section>
<section class="stats"><div><b>01</b><span>Upload invoice PDF</span></div><div><b>02</b><span>Extract invoice details</span></div><div><b>03</b><span>Generate ASYCUDA XML</span></div><div><b>04</b><span>Download your file</span></div></section>
<section id="how" class="section"><div class="section-heading"><span class="eyebrow">HOW IT WORKS</span><h2>From PDF to structured XML.</h2><p>Designed around your ASYCUDA XML template and invoice-to-item workflow.</p></div><div class="feature-grid"><article class="feature"><span>01</span><h3>Upload PDF</h3><p>Submit a text-based commercial invoice PDF from your secure dashboard.</p></article><article class="feature"><span>02</span><h3>Parse invoice</h3><p>Extract supported product rows, quantities, rates, totals and invoice details.</p></article><article class="feature"><span>03</span><h3>Build XML</h3><p>Populate the supplied ASYCUDA structure and validate the generated XML.</p></article></div></section>
<section class="price-band"><div><span class="eyebrow">FULL ACCESS</span><h2>One simple access payment.</h2><p>Account access is enabled after the administrator verifies your payment.</p></div><div class="price">NPR <strong>5,000</strong><small>per access period</small><a class="btn light" href="register.php">Get access</a></div></section>
<?php page_footer(); ?>
