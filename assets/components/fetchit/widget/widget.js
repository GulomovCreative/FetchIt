/*
 * The dashboard widget of FetchIt: a reason pointed at or focused is
 * highlighted in the ring and in the list together, with its numbers in the
 * middle of the ring. Without this script every number is still in the list.
 */
(function () {
  if (window.fetchitWidget) {
    return
  }
  window.fetchitWidget = true

  let shown = null

  function find (target) {
    return target instanceof Element ? target.closest('.fetchit-widget [data-key]') : null
  }

  function show (target) {
    // Nothing under the pointer: back to the item with the focus, if any.
    const next = find(target) || find(document.activeElement)
    if (next === shown) {
      return
    }
    if (shown) {
      toggle(shown, false)
    }
    shown = next
    if (shown) {
      toggle(shown, true)
    }
  }

  function toggle (element, active) {
    const root = element.closest('.fetchit-widget')
    const same = root.querySelectorAll('[data-key="' + element.dataset.key + '"]')
    const centers = root.querySelectorAll('.fetchit-widget__center')
    root.classList.toggle('is-active', active)
    same.forEach(function (one) {
      one.classList.toggle('is-active', active)
      if (active && one.dataset.name) {
        [one.dataset.name, one.dataset.count, one.dataset.share].forEach(function (text, i) {
          centers[1].children[i].textContent = text
        })
      }
    })
    centers[0].hidden = active
    centers[1].hidden = !active
  }

  document.addEventListener('pointerover', function (event) {
    show(event.target)
  })
  document.addEventListener('focusin', function (event) {
    show(event.target)
  })
  document.addEventListener('focusout', function () {
    show(null)
  })
})()
