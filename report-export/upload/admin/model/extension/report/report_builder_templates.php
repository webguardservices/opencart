<?php
class ModelExtensionReportReportBuilderTemplates extends Model {
	public function getTemplates() {
		return array(
			'best_sellers' => array(
				'name' => 'Best sellers', 'description' => 'Products ranked by units sold in the last 30 days.',
				'filters' => array('filter_source' => 'order_lines', 'filter_fields' => 'product,model', 'filter_totals' => 'quantity,revenue,orders', 'filter_range' => 'last_30', 'filter_sort' => 'quantity', 'filter_dir' => 'desc')
			),
			'part_numbers' => array(
				'name' => 'Sales by SKU / MPN', 'description' => 'Part numbers and variants with quantity and sales amounts.',
				'filters' => array('filter_source' => 'order_lines', 'filter_fields' => 'mpn,sku,model,product,options', 'filter_totals' => 'quantity,revenue', 'filter_range' => 'last_30', 'filter_sort' => 'revenue', 'filter_dir' => 'desc')
			),
			'unsold_stock' => array(
				'name' => 'Stock without sales', 'description' => 'Enabled, in-stock products with no sales in the last 90 days.',
				'filters' => array('filter_source' => 'products', 'filter_fields' => 'product_id,name,model,stock', 'filter_totals' => 'sold,revenue', 'filter_range' => 'last_90', 'filter_focus' => 'unsold', 'filter_sort' => 'stock', 'filter_dir' => 'desc')
			),
			'repeat_customers' => array(
				'name' => 'Repeat customers', 'description' => 'Registered customers with at least two recorded orders.',
				'filters' => array('filter_source' => 'customers', 'filter_fields' => 'customer_id,name,email', 'filter_totals' => 'orders,spent,last_order', 'filter_range' => 'custom', 'filter_focus' => 'repeat', 'filter_sort' => 'spent', 'filter_dir' => 'desc')
			),
			'monthly_sales' => array(
				'name' => 'Monthly sales', 'description' => 'Order counts and order totals by month for this year.',
				'filters' => array('filter_source' => 'orders', 'filter_fields' => 'month', 'filter_totals' => 'orders,revenue,average', 'filter_range' => 'this_year', 'filter_sort' => 'month', 'filter_dir' => 'asc')
			),
			'low_stock' => array(
				'name' => 'Low stock', 'description' => 'Enabled products at or below a stock threshold you choose.',
				'filters' => array('filter_source' => 'products', 'filter_fields' => 'product_id,name,model,stock', 'filter_totals' => '-', 'filter_range' => 'custom', 'filter_focus' => 'low_stock', 'filter_threshold' => '10', 'filter_sort' => 'stock', 'filter_dir' => 'asc')
			)
		);
	}
}
