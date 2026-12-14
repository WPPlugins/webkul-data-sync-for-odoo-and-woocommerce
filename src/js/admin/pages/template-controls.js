/** Apply server-provided dimensions and bind shared template controls. */
export default function initTemplateControls() {
  document.querySelectorAll('[data-height-percent], [data-width-percent]').forEach(element => {
    ['height', 'width'].forEach(property => {
      const value = element.getAttribute(`data-${property}-percent`);
      if (value !== null && Number.isFinite(Number(value))) {
        element.style[property] = `${Math.max(0, Math.min(100, Number(value)))}%`;
      }
    });
  });
  document.querySelectorAll('[data-dismiss-target]').forEach(button => {
    button.addEventListener('click', () => {
      const target = document.getElementById(button.dataset.dismissTarget);
      if (target) {
        target.style.display = 'none';
      }
    });
  });
  document.querySelectorAll('[data-monitor-refresh]').forEach(button => {
    button.addEventListener('click', () => window.location.reload());
  });
  document.querySelectorAll('[data-submit-on-change]').forEach(select => {
    select.addEventListener('change', () => {
      if (select.form) {
        select.form.submit();
      }
    });
  });
}
