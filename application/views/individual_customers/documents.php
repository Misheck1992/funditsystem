<?php $doc_escape=function($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}; ?>
<section class="card" id="customer-documents"><div class="card-body">
<h3>Loan application documents</h3><p class="text-muted">Add identity, address, income and supporting records for this customer's loan assessment.</p>
<?php if ($can_upload_documents): ?>
<form method="post" action="<?= site_url('Customer_documents/upload/' . (int)$id) ?>" enctype="multipart/form-data">
<?php if ($this->config->item('csrf_protection')): ?><input type="hidden" name="<?= $this->security->get_csrf_token_name() ?>" value="<?= $this->security->get_csrf_hash() ?>"><?php endif; ?>
<div class="row align-items-end"><div class="col-md-4"><label>Document type</label><select name="document_type" class="form-control" required><option value="">Select document type</option><?php foreach ($document_types as $value=>$label): ?><option value="<?= $doc_escape($value) ?>"><?= $doc_escape($label) ?></option><?php endforeach; ?></select></div>
<div class="col-md-5"><label>Choose file</label><input type="file" name="document" class="form-control" style="display:block" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx" required><small>PDF, images, Word or Excel. Maximum 10 MB.</small></div>
<div class="col-md-3"><button type="submit" class="btn btn-primary">Upload document</button></div></div>
</form><hr><?php endif; ?>
<div class="table-responsive"><table class="table"><thead><tr><th>Document</th><th>Type</th><th>Uploaded</th><th></th></tr></thead><tbody>
<?php foreach ($customer_documents as $document): ?><tr><td><?= $doc_escape($document->file_name) ?></td><td><?= $doc_escape($document->description) ?></td><td><?= $doc_escape($document->date_added) ?></td><td><a class="btn btn-sm btn-outline-primary" href="<?= site_url('Customer_documents/download/' . (int)$document->id) ?>">Download</a></td></tr><?php endforeach; ?>
<?php if (!$customer_documents): ?><tr><td colspan="4" class="text-muted">No loan application documents uploaded yet.</td></tr><?php endif; ?>
</tbody></table></div></div></section>
