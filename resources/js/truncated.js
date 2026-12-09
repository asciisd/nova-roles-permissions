/**
 * Reports whether an element's text is cut off by `text-overflow: ellipsis`.
 *
 * Usage: v-truncated="(isTruncated) => …". The callback runs on mount and
 * whenever the element is resized (window resize, a group opening), so a
 * tooltip can be enabled only for labels that do not fit.
 */
export const vTruncated = {
  mounted(el, binding) {
    el._rpTruncatedCallback = binding.value
    el._rpTruncatedCheck = () => el._rpTruncatedCallback(el.scrollWidth > el.clientWidth)
    el._rpTruncatedObserver = new ResizeObserver(el._rpTruncatedCheck)
    el._rpTruncatedObserver.observe(el)
    el._rpTruncatedCheck()
  },
  updated(el, binding) {
    el._rpTruncatedCallback = binding.value
  },
  unmounted(el) {
    el._rpTruncatedObserver?.disconnect()
  },
}
