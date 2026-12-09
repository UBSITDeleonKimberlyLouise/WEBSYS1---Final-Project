    </main>
</div>
<?php if (!isPrintView()): ?>
<div class="print-modal" data-print-modal hidden>
    <div class="print-modal-box" role="dialog" aria-modal="true" aria-label="Print preview">
        <div class="print-modal-bar">
            <strong>Print preview</strong>
            <div class="d-flex gap-2">
                <button class="btn btn-light btn-sm" type="button" data-print-now>Print</button>
                <button class="btn btn-outline-light btn-sm" type="button" data-print-close>Close</button>
            </div>
        </div>
        <iframe class="print-modal-frame" title="Print preview" data-print-frame></iframe>
    </div>
</div>
<script src="../assets/portal.js"></script>
<?php endif; ?>
<script src="../assets/bootstrap.bundle.min.js"></script>
</body>
</html>
