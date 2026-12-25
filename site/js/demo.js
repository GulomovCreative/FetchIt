// The demos of the landing page: the spam checks are an illustration, and
// proof-of-work is solved by the script of the package (js/fetchit.js).

const ru = document.documentElement.lang === 'ru'
const texts = ru ? {
  busy: 'Решаем…',
  done: 'Решено',
  copy: 'Скопировать',
  copied: 'Скопировано',
  failed: 'Не вышло',
} : {
  busy: 'Solving…',
  done: 'Solved',
  copy: 'Copy',
  copied: 'Copied',
  failed: 'Failed',
}

const $ = (id) => document.getElementById(id)
const calm = matchMedia('(prefers-reduced-motion: reduce)')

/** Run `start` once, when the element comes into view. */
function onView (element, start) {
  new IntersectionObserver((entries, observer) => {
    if (entries.some(entry => entry.isIntersecting)) {
      observer.disconnect()
      start()
    }
  }, { threshold: 0.5 }).observe(element)
}

document.querySelectorAll('[data-needs-js]').forEach(button => { button.disabled = false })

/* The light that follows the mouse */

const mouse = matchMedia('(hover: hover) and (pointer: fine)')
const surfaces = [...document.querySelectorAll('.card, .window')]
let place
let frame

function shine () {
  frame = undefined
  const boxes = surfaces.map(surface => surface.getBoundingClientRect())
  surfaces.forEach(({ style }, i) => {
    style.setProperty('--x', `${place.clientX - boxes[i].left}px`)
    style.setProperty('--y', `${place.clientY - boxes[i].top}px`)
  })
  document.documentElement.dataset.light = ''
}

function follow (event) {
  if (event.type === 'pointermove') place = event.pointerType === 'mouse' ? event : undefined
  if (place && mouse.matches && !calm.matches) frame ??= requestAnimationFrame(shine)
}

function darken () {
  cancelAnimationFrame(frame)
  place = frame = undefined
  delete document.documentElement.dataset.light
}

addEventListener('pointermove', follow, { passive: true })
addEventListener('scroll', follow, { passive: true })
document.documentElement.addEventListener('pointerleave', darken)
calm.addEventListener('change', darken)

/* The tabs of the window */

const tabs = [...$('tabs').children]

function openTab (tab) {
  tabs.forEach(item => {
    const open = item === tab
    item.setAttribute('aria-selected', String(open))
    item.tabIndex = open ? 0 : -1
    $(item.getAttribute('aria-controls')).toggleAttribute('data-shown', open)
  })
  tab.focus()
}

$('tabs').addEventListener('click', ({ target }) => { if (target.closest('[role="tab"]')) openTab(target) })
$('tabs').addEventListener('keydown', event => {
  // Two tabs: either arrow leads to the other one.
  if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
    event.preventDefault()
    openTab(tabs.find(tab => tab !== event.target))
  }
})

/* The blocks of code */

const shownCode = (block) => block.querySelector('pre[data-shown], pre:not([data-for])')

/** Fades the right edge while a part of the code is behind it. */
function fade (block) {
  const code = shownCode(block)
  block.toggleAttribute('data-more', code.scrollWidth - code.clientWidth - code.scrollLeft > 1)
}

document.querySelectorAll('.code').forEach(block => {
  new ResizeObserver(() => fade(block)).observe(block)
  block.addEventListener('scroll', () => fade(block), { capture: true, passive: true })

  const button = block.querySelector('.copy')
  let timer
  button.hidden = !navigator.clipboard
  button.addEventListener('click', async () => {
    const state = await navigator.clipboard.writeText(shownCode(block).textContent).then(() => 'copied', () => 'failed')
    button.dataset.state = state
    button.textContent = $('copied').textContent = texts[state]
    clearTimeout(timer)
    timer = setTimeout(() => {
      delete button.dataset.state
      button.textContent = texts.copy
      $('copied').textContent = ''
    }, 2000)
  })
})

/* The checks. The states are set at once, and CSS plays them in turn. */

const stops = { blind: 0, flood: 1, greedy: 2, hasty: 3, person: 4 }
const checks = $('checks')

$('senders').addEventListener('click', ({ target }) => {
  const sender = target.closest('[data-sender]')?.dataset.sender
  if (!sender) {
    return
  }
  const result = sender === 'person' ? 'pass' : 'stop'
  document.querySelectorAll('[data-sender]').forEach(button => {
    button.setAttribute('aria-pressed', String(button.dataset.sender === sender))
  })
  // Drops the animations of the run before, also of one that still goes on.
  delete checks.dataset.run
  void checks.offsetWidth
  checks.querySelectorAll('li').forEach((step, at) => {
    delete step.dataset.result
    if (at <= stops[sender]) {
      step.dataset.result = at < stops[sender] ? 'pass' : result
    }
  })
  checks.style.setProperty('--stop', stops[sender])
  $('outcome').dataset.result = result
  $('outcome').querySelectorAll('[data-for]').forEach(text => { text.toggleAttribute('data-shown', text.dataset.for === sender) })
  checks.dataset.run = ''
})

/* The events: a tool shows its example */

$('tools').addEventListener('click', ({ target }) => {
  const tool = target.closest('[data-tool]')?.dataset.tool
  if (tool) {
    document.querySelectorAll('[data-tool]').forEach(button => {
      button.setAttribute('aria-pressed', String(button.dataset.tool === tool))
    })
    $('examples').querySelectorAll('pre').forEach(example => { example.toggleAttribute('data-shown', example.dataset.for === tool) })
    $('example-name').textContent = shownCode($('examples')).getAttribute('aria-label')
    fade($('examples'))
  }
})

onView($('chain'), () => { $('chain').dataset.run = '' })

/* Proof-of-work */

const bits = 16

const newToken = () => {
  const hex = (bytes) => Array.from(crypto.getRandomValues(new Uint8Array(bytes)), b => b.toString(16).padStart(2, '0')).join('')
  return `demo.${Math.floor(Date.now() / 1000)}.${hex(8)}.${hex(16)}`
}

const format = (value, options) => value.toLocaleString(document.documentElement.lang, options)

async function showHash (text) {
  const digest = new Uint8Array(await crypto.subtle.digest('SHA-256', new TextEncoder().encode(text)))
  const hash = Array.from(digest, byte => byte.toString(16).padStart(2, '0')).join('')
  const zeros = document.createElement('b')
  zeros.textContent = /^0{0,4}/.exec(hash)[0]
  $('pow-hash').replaceChildren(zeros, hash.slice(zeros.textContent.length))
}

// The solver of the package lets the page work after every 2000 tries, through
// a new MessageChannel. Counting those tells how far it is.
let tries = 0
window.MessageChannel = class extends MessageChannel {
  constructor () {
    super()
    tries += 2000
  }
}

// All the tries on this page and their time: together they give the speed.
let made = 0
let spent = 0

async function solveOne (token) {
  // On a form that is not on the page.
  const instance = new FetchIt(document.createElement('form'), { action: 'pow', actionUrl: location.href, assetsUrl: '', pageId: 1, pow: bits })
  const start = performance.now()
  const solution = await instance.solution(token)
  const ms = performance.now() - start
  instance.destroy()
  const count = Number(solution) + 1
  made += count
  spent += ms
  return { solution, ms, count }
}

async function solvePow () {
  const card = $('pow')
  $('pow-again').disabled = true
  card.dataset.state = 'busy'
  $('pow-state').textContent = texts.busy
  $('pow-one').textContent = $('pow-bot').textContent = '…'
  const token = newToken()
  let solved = false
  const frame = async () => {
    if (!solved) {
      $('pow-tries').textContent = format(tries)
      await showHash(`${token}:${tries}`)
      requestAnimationFrame(frame)
    }
  }
  tries = 0
  if (!calm.matches) {
    requestAnimationFrame(frame)
  }
  const { solution, ms, count } = await solveOne(token)
  solved = true
  // A lucky solution is too short to measure the speed by.
  while (made < 20000) {
    await solveOne(newToken())
  }
  await showHash(`${token}:${solution}`)
  $('pow-tries').textContent = format(count)
  $('pow-one').textContent = format(Math.max(1, Math.round(ms)), { style: 'unit', unit: 'millisecond' })
  // A try fits with a chance of 1 in 2 ** bits, so a form takes that many on
  // average. Milliseconds for one form are seconds for 1000.
  const seconds = spent / made * 2 ** bits
  $('pow-bot').textContent = seconds < 60
    ? format(Math.round(seconds), { style: 'unit', unit: 'second' })
    : format(seconds / 60, { style: 'unit', unit: 'minute', maximumFractionDigits: 1 })
  $('pow-state').textContent = texts.done
  card.dataset.state = 'done'
  $('pow-again').disabled = false
}

$('pow-again').addEventListener('click', async () => {
  await solvePow()
  $('pow-again').focus({ preventScroll: true })
})
onView($('pow'), solvePow)
