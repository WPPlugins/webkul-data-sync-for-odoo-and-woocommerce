/** Admin entry point for the PHP-rendered WordPress screens. */
import initPages from './pages';
import '../../scss/admin.scss';
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initPages);
} else {
  initPages();
}
window.WkodooconnAdmin = {
  init: initPages
};
