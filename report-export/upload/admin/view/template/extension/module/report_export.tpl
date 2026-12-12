<?php echo $header; ?><?php echo $column_left; ?>
<div id="content">
  <div class="page-header">
    <div class="container-fluid">
      <div class="pull-right">
        <button type="submit" form="form-export" data-toggle="tooltip" title="<?php echo $button_save; ?>" class="btn btn-primary"><i class="fa fa-save"></i></button>
        <a href="<?php echo $cancel; ?>" data-toggle="tooltip" title="<?php echo $button_cancel; ?>" class="btn btn-default"><i class="fa fa-reply"></i></a>
      </div>
      <h1><?php echo $heading_title; ?></h1>
      <ul class="breadcrumb">
        <?php foreach ($breadcrumbs as $breadcrumb) { ?>
        <li><a href="<?php echo $breadcrumb['href']; ?>"><?php echo $breadcrumb['text']; ?></a></li>
        <?php } ?>
      </ul>
    </div>
  </div>
  <div class="container-fluid">
    <?php if ($error_warning) { ?>
    <div class="alert alert-danger alert-dismissible"><i class="fa fa-exclamation-circle"></i> <?php echo $error_warning; ?>
      <button type="button" class="close" data-dismiss="alert">&times;</button>
    </div>
    <?php } ?>
    <?php if ($success) { ?>
    <div class="alert alert-success alert-dismissible"><i class="fa fa-check-circle"></i> <?php echo $success; ?>
      <button type="button" class="close" data-dismiss="alert">&times;</button>
    </div>
    <?php } ?>
    <div class="panel panel-default">
      <div class="panel-heading"><h3 class="panel-title"><?php echo $text_edit; ?></h3></div>
      <div class="panel-body">
        <form action="<?php echo $action; ?>" method="post" enctype="multipart/form-data" id="form-export" class="form-horizontal">
          <ul class="nav nav-tabs">
            <li class="active"><a href="#tab-general" data-toggle="tab"><?php echo $tab_general; ?></a></li>
            <li><a href="#tab-formats" data-toggle="tab"><?php echo $tab_formats; ?></a></li>
            <li><a href="#tab-limits" data-toggle="tab"><?php echo $tab_limits; ?></a></li>
            <li><a href="#tab-log" data-toggle="tab"><?php echo $tab_log; ?></a></li>
          </ul>
          <div class="tab-content" style="padding-top:20px;">
            <div class="tab-pane active" id="tab-general">
              <div class="form-group">
                <label class="col-sm-3 control-label" for="input-status"><?php echo $entry_status; ?></label>
                <div class="col-sm-9">
                  <select name="module_report_export_status" id="input-status" class="form-control">
                    <option value="1"<?php if ($module_report_export_status) { echo ' selected="selected"'; } ?>><?php echo $text_enabled; ?></option>
                    <option value="0"<?php if (!$module_report_export_status) { echo ' selected="selected"'; } ?>><?php echo $text_disabled; ?></option>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-3 control-label" for="input-lists"><?php echo $entry_show_lists; ?></label>
                <div class="col-sm-9">
                  <select name="module_report_export_show_lists" id="input-lists" class="form-control">
                    <option value="1"<?php if ($module_report_export_show_lists) { echo ' selected="selected"'; } ?>><?php echo $text_enabled; ?></option>
                    <option value="0"<?php if (!$module_report_export_show_lists) { echo ' selected="selected"'; } ?>><?php echo $text_disabled; ?></option>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-3 control-label" for="input-reports"><?php echo $entry_show_reports; ?></label>
                <div class="col-sm-9">
                  <select name="module_report_export_show_reports" id="input-reports" class="form-control">
                    <option value="1"<?php if ($module_report_export_show_reports) { echo ' selected="selected"'; } ?>><?php echo $text_enabled; ?></option>
                    <option value="0"<?php if (!$module_report_export_show_reports) { echo ' selected="selected"'; } ?>><?php echo $text_disabled; ?></option>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-3 control-label" for="input-filename"><?php echo $entry_filename; ?></label>
                <div class="col-sm-9"><input type="text" name="module_report_export_filename" value="<?php echo $module_report_export_filename; ?>" id="input-filename" class="form-control" placeholder="{name}_{date}" /></div>
              </div>
              <div class="form-group">
                <label class="col-sm-3 control-label" for="input-hidden"><?php echo $entry_hidden_routes; ?></label>
                <div class="col-sm-9"><textarea name="module_report_export_hidden_routes" id="input-hidden" rows="3" class="form-control" placeholder="catalog/review"><?php echo $module_report_export_hidden_routes; ?></textarea></div>
              </div>
              <details style="margin:12px 0;"><summary><?php echo $catalog_requirements; ?></summary><dl class="dl-horizontal" style="margin-top:12px;"><dt>OpenCart</dt><dd><?php echo htmlspecialchars($export_requirements['opencart'], ENT_QUOTES, 'UTF-8'); ?></dd><dt>PHP</dt><dd><?php echo htmlspecialchars($export_requirements['php'], ENT_QUOTES, 'UTF-8'); ?> (<?php echo $catalog_php_requirement; ?>)</dd><dt>mbstring</dt><dd><?php echo $export_requirements['mbstring'] ? $catalog_available : $catalog_missing; ?></dd></dl></details>
            </div>
            <div class="tab-pane" id="tab-formats">
              <h4><?php echo $tab_excel; ?></h4>
              <div class="form-group">
                <div class="col-sm-offset-3 col-sm-9">
                  <div class="checkbox"><label><input type="checkbox" name="module_report_export_excel_numbers" value="1"<?php if ($module_report_export_excel_numbers) { echo ' checked="checked"'; } ?> /> <?php echo $entry_excel_numbers; ?></label></div>
                  <div class="checkbox"><label><input type="checkbox" name="module_report_export_excel_freeze" value="1"<?php if ($module_report_export_excel_freeze) { echo ' checked="checked"'; } ?> /> <?php echo $entry_excel_freeze; ?></label></div>
                  <div class="checkbox"><label><input type="checkbox" name="module_report_export_excel_filter" value="1"<?php if ($module_report_export_excel_filter) { echo ' checked="checked"'; } ?> /> <?php echo $entry_excel_filter; ?></label></div>
                </div>
              </div>
              <hr />
              <h4><?php echo $tab_csv; ?></h4>
              <div class="form-group">
                <label class="col-sm-3 control-label" for="input-delimiter"><?php echo $entry_delimiter; ?></label>
                <div class="col-sm-9">
                  <select name="module_report_export_delimiter" id="input-delimiter" class="form-control">
                    <?php foreach ($delimiters as $delimiter) { ?>
                    <option value="<?php echo $delimiter['value']; ?>"<?php if ($delimiter['value'] == $module_report_export_delimiter) { echo ' selected="selected"'; } ?>><?php echo $delimiter['text']; ?></option>
                    <?php } ?>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <div class="col-sm-offset-3 col-sm-9">
                  <div class="checkbox"><label><input type="checkbox" name="module_report_export_bom" value="1"<?php if ($module_report_export_bom) { echo ' checked="checked"'; } ?> /> <?php echo $entry_bom; ?></label></div>
                </div>
              </div>
            </div>
            <div class="tab-pane" id="tab-limits">
              <div class="form-group">
                <label class="col-sm-3 control-label" for="input-rows"><?php echo $entry_max_rows; ?></label>
                <div class="col-sm-9"><input type="number" min="100" max="200000" name="module_report_export_max_rows" value="<?php echo $module_report_export_max_rows; ?>" id="input-rows" class="form-control" /></div>
              </div>
              <div class="form-group">
                <label class="col-sm-3 control-label" for="input-pages"><?php echo $entry_max_pages; ?></label>
                <div class="col-sm-9"><input type="number" min="1" max="5000" name="module_report_export_max_pages" value="<?php echo $module_report_export_max_pages; ?>" id="input-pages" class="form-control" /></div>
              </div>
            </div>
            <div class="tab-pane" id="tab-log">
              <div class="form-group">
                <label class="col-sm-3 control-label" for="input-log"><?php echo $entry_log; ?></label>
                <div class="col-sm-9">
                  <select name="module_report_export_log" id="input-log" class="form-control">
                    <option value="1"<?php if ($module_report_export_log) { echo ' selected="selected"'; } ?>><?php echo $text_enabled; ?></option>
                    <option value="0"<?php if (!$module_report_export_log) { echo ' selected="selected"'; } ?>><?php echo $text_disabled; ?></option>
                  </select>
                </div>
              </div>
              <div class="table-responsive">
                <table class="table table-bordered table-hover">
                  <thead>
                    <tr>
                      <td><?php echo $column_date; ?></td>
                      <td><?php echo $column_user; ?></td>
                      <td><?php echo $column_name; ?></td>
                      <td><?php echo $column_format; ?></td>
                      <td class="text-right"><?php echo $column_rows; ?></td>
                      <td><?php echo $column_ip; ?></td>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if ($logs) { ?>
                    <?php foreach ($logs as $log) { ?>
                    <tr>
                      <td><?php echo $log['date_added']; ?></td>
                      <td><?php echo $log['username']; ?></td>
                      <td><?php echo $log['name']; ?></td>
                      <td><?php echo $log['format']; ?></td>
                      <td class="text-right"><?php echo $log['row_count']; ?></td>
                      <td><?php echo $log['ip']; ?></td>
                    </tr>
                    <?php } ?>
                    <?php } else { ?>
                    <tr><td class="text-center" colspan="6"><?php echo $text_no_log; ?></td></tr>
                    <?php } ?>
                  </tbody>
                </table>
              </div>
              <?php if ($logs) { ?><button type="submit" formaction="<?php echo $clear; ?>" formmethod="post" class="btn btn-default" onclick="return confirm('<?php echo $text_confirm; ?>');"><i class="fa fa-trash-o"></i> <?php echo $button_clear; ?></button><?php } ?>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<?php echo $footer; ?>
