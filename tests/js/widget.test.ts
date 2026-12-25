import { beforeEach, expect, it } from 'vitest'
import '../../assets/components/fetchit/widget/widget.js'

const row = (key: string, name: string) =>
  `<li data-key="${key}" data-name="${name}" data-count="3" data-share="30% of refusals" tabindex="0"><i></i></li>`

// The parts of the markup of elements/widgets/fetchit.php the script works with.
beforeEach(() => {
  document.body.innerHTML = `<p id="outside"></p><div class="fetchit-widget">
    <svg><circle data-key="trap"/><circle data-key="rate"/></svg>
    <div class="fetchit-widget__center">10</div>
    <div class="fetchit-widget__center" hidden><span></span><b></b><span></span></div>
    <ul>${row('trap', 'Trap field')}${row('rate', 'Limit')}</ul></div>`
})

const find = (selector: string) => document.querySelector<HTMLElement>(selector)!
const active = () => [...document.querySelectorAll('[data-key].is-active')].map(e => `${e.tagName.toLowerCase()} ${e.getAttribute('data-key')}`)
const point = (selector: string) => find(selector).dispatchEvent(new Event('pointerover', { bubbles: true }))
const centers = () => [...document.querySelectorAll<HTMLElement>('.fetchit-widget__center')]

it('highlights the arc and the row of a reason together', () => {
  point('circle[data-key="trap"]')
  expect(active()).toEqual(['circle trap', 'li trap'])
  expect(centers().map(e => e.hidden)).toEqual([true, false])
  expect([...centers()[1].children].map(e => e.textContent)).toEqual(['Trap field', '3', '30% of refusals'])

  point('li[data-key="rate"] i')
  expect(active()).toEqual(['circle rate', 'li rate'])

  point('#outside')
  expect(active()).toEqual([])
  expect(centers().map(e => e.hidden)).toEqual([false, true])
})

it('follows the focus of the keyboard, and returns to it after the pointer', () => {
  find('li[data-key="rate"]').focus()
  expect(active()).toEqual(['circle rate', 'li rate'])

  point('circle[data-key="trap"]')
  expect(active()).toEqual(['circle trap', 'li trap'])
  point('#outside')
  expect(active()).toEqual(['circle rate', 'li rate'])

  find('li[data-key="rate"]').blur()
  expect(active()).toEqual([])
})
