<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/dashboard_helpers.php';
$context = dashboard_context();
$pageTitle = 'Gallery';
$images = [];
$errorMessage = '';

if ($context['error'] === '') {
    try {
        $pdo = $context['pdo'];
        $salonId = $context['salon_id'];
        dashboard_optional_tables($pdo);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!dashboard_csrf_post()) {
                throw new RuntimeException('Your session expired. Refresh and try again.');
            }
            $action = (string) ($_POST['action'] ?? '');
            if ($action === 'upload') {
                $imagePath = dashboard_upload_image($_FILES['image'] ?? [], 'gallery');
                if ($imagePath === '') {
                    throw new RuntimeException('Choose an image to upload.');
                }
                $imageType = (string) ($_POST['image_type'] ?? 'work');
                if (!in_array($imageType, ['work', 'before', 'after'], true)) {
                    throw new RuntimeException('Choose a valid image type.');
                }
                dashboard_insert_values($pdo, 'gallery', $salonId, [
                    [['image_path'], $imagePath],
                    [['caption'], trim((string) ($_POST['caption'] ?? ''))],
                    [['image_type'], $imageType],
                    [['sort_order'], 0],
                ]);
                dashboard_flash('success', 'Gallery image uploaded.');
            } elseif ($action === 'delete') {
                $imageId = (int) ($_POST['record_id'] ?? 0);
                $statement = $pdo->prepare('SELECT image_path FROM gallery WHERE id = :id AND salon_id = :salon_id');
                $statement->execute(['id' => $imageId, 'salon_id' => $salonId]);
                $imagePath = (string) $statement->fetchColumn();
                if ($imagePath === '') {
                    throw new RuntimeException('Gallery image not found.');
                }
                dashboard_delete_scoped($pdo, 'gallery', $imageId, $salonId);
                dashboard_remove_upload($imagePath);
                dashboard_flash('success', 'Gallery image removed.');
            } else {
                throw new RuntimeException('Unsupported gallery action.');
            }
            header('Location: gallery.php');
            exit;
        }
        $images = dashboard_records($pdo, 'gallery', $salonId, 'sort_order ASC');
    } catch (PDOException $exception) {
        error_log('Dashboard gallery error: ' . $exception->getMessage());
        $errorMessage = 'Gallery images could not be loaded or saved.';
    } catch (RuntimeException $exception) {
        $errorMessage = $exception->getMessage();
    }
}

dashboard_page_start($pageTitle, 'gallery', $context);
dashboard_show_flash();
if ($errorMessage !== ''): ?><p class="dashboard-alert" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if ($context['error'] === ''): ?>
<section class="dashboard-form-card"><h2 data-i18n="uploadGallery">Upload gallery image</h2>
    <form method="post" action="gallery.php" enctype="multipart/form-data" data-dashboard-submit>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="upload">
        <div class="dashboard-form-grid">
            <label class="form-field"><span data-i18n="image">Image</span><input type="file" name="image" accept="image/jpeg,image/png,image/webp" required data-image-preview="#gallery-preview"></label>
            <label class="form-field"><span data-i18n="beforeAfter">Image type</span><select name="image_type"><option value="work" data-i18n="work">Work</option><option value="before" data-i18n="before">Before</option><option value="after" data-i18n="after">After</option></select></label>
            <label class="form-field form-field--wide"><span data-i18n="caption">Caption</span><input name="caption" maxlength="255"></label>
        </div><img id="gallery-preview" class="dashboard-upload-preview" alt="" hidden>
        <div class="dashboard-form-actions"><button class="button button--plum" type="submit" data-i18n="uploadGallery">Upload gallery image</button></div>
    </form>
</section>
<?php if ($images): ?><section class="dashboard-gallery-grid" aria-label="Gallery images">
    <?php foreach ($images as $image): ?>
        <article class="dashboard-gallery-card"><img src="../<?= e(ltrim((string) salon_value($image, ['image_path'], ''), '/')) ?>" alt="<?= e(salon_value($image, ['caption'], 'Salon work')) ?>" loading="lazy">
            <div><strong><?= e(salon_value($image, ['caption'], ucfirst((string) salon_value($image, ['image_type'], 'work')))) ?></strong>
                <form method="post" action="gallery.php" data-dashboard-submit data-confirm="Remove this image?" data-i18n-confirm="removeGalleryImageConfirm"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="record_id" value="<?= (int) salon_value($image, ['id'], 0) ?>"><button class="button button--small button--text" type="submit" data-i18n="delete">Delete</button></form>
            </div>
        </article>
    <?php endforeach; ?>
</section><?php else: ?><p class="dashboard-empty" style="margin-top:16px"><span class="dashboard-empty__icon" aria-hidden="true">▧</span><span data-i18n="noGallery">Photos will be added to the gallery soon.</span></p><?php endif; ?>
<?php endif; ?>
<?php dashboard_page_end(); ?>
