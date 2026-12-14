    </div><!-- /.p-3 -->
  </div><!-- /.flex-grow-1 -->
</div><!-- /.nx-admin-shell -->

<!-- PWA Install Help Modal -->
<div class="modal fade" id="pwaInstallHelpModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg rounded-4">
      <div class="modal-header border-0">
        <h5 class="modal-title fw-bold" data-pwa-modal-title data-default-title="Install Admin App"><i data-pwa-modal-icon data-default-icon="bi bi-phone me-2 text-primary" class="bi bi-phone me-2 text-primary"></i><span data-pwa-modal-title-text>Install Admin App</span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body pt-0">
        <p class="text-muted mb-3" data-pwa-help-text></p>
        <div class="d-flex justify-content-end gap-2">
          <button type="button" class="btn btn-outline-warning btn-sm rounded-pill d-none" data-pwa-reset-btn>
            Reset Install Status
          </button>
          <button type="button" class="btn btn-primary btn-sm rounded-pill px-3" data-bs-dismiss="modal">Got It</button>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(rel_url('assets/js/pwa.js')) ?>?v=9"></script>
</body>
</html>
