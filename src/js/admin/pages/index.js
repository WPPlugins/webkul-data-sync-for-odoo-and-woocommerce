import initTemplateControls from './template-controls';
import initConnection from './connection-controls';
import initCategoryMapping from './category-mapping';
import initMonitorStatus from './monitor-status';
import initMonitorActivity from './monitor-activity';
import initOrders from './orders';
import initProducts from './products';
import initCustomers from './customers';
import initSettings from './settings-form';
import initPaymentMapping from './payment-mapping';
let initialized = false;

/** Initialize only the PHP-rendered pages that supplied configuration. */
export default function initPages() {
  if (initialized) {
    return;
  }
  initialized = true;
  initTemplateControls();
  if (window.wkodooconn_connection) {
    initConnection(window.wkodooconn_connection);
  }
  if (window.wkodooconn_category_mapping) {
    initCategoryMapping(window.wkodooconn_category_mapping);
  }
  if (window.wkodooconn_monitor_status) {
    initMonitorStatus(window.wkodooconn_monitor_status);
  }
  if (window.wkodooconn_monitor_activity) {
    initMonitorActivity(window.wkodooconn_monitor_activity);
  }
  if (window.wkodooconn_orders) {
    initOrders(window.wkodooconn_orders);
  }
  if (window.wkodooconn_products) {
    initProducts(window.wkodooconn_products);
  }
  if (window.wkodooconn_customers) {
    initCustomers(window.wkodooconn_customers);
  }
  if (window.wkodooconn_settings) {
    initSettings(window.wkodooconn_settings);
  }
  if (window.wkodooconn_payment_mapping) {
    initPaymentMapping(window.wkodooconn_payment_mapping);
  }
}
