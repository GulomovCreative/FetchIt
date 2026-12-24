// The demos of the landing page: the spam checks are an illustration, and
// proof-of-work is solved by the script of the package (js/fetchit.js).

const ru = document.documentElement.lang === 'ru'
const texts = ru ? {
  busy: 'Решаем…',
  done: 'Решено',
} : {
  busy: 'Solving…',
  done: 'Solved',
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
  }
})

onView($('chain'), () => { $('chain').dataset.run = '' })

/* Proof-of-work */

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

async function solvePow () {
  const card = $('pow')
  $('pow-again').disabled = true
  card.dataset.state = 'busy'
  $('pow-state').textContent = texts.busy
  $('pow-one').textContent = $('pow-bot').textContent = '…'
  // At 16 bits, on a form that is not on the page.
  const instance = new FetchIt(document.createElement('form'), { action: 'pow', actionUrl: location.href, assetsUrl: '', pageId: 1, pow: 16 })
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
  const start = performance.now()
  const solution = await instance.solution(token)
  const ms = Math.max(1, Math.round(performance.now() - start))
  solved = true
  instance.destroy()
  await showHash(`${token}:${solution}`)
  $('pow-tries').textContent = format(Number(solution) + 1)
  $('pow-one').textContent = format(ms, { style: 'unit', unit: 'millisecond' })
  $('pow-bot').textContent = format(ms / 60, { style: 'unit', unit: 'minute', maximumFractionDigits: 1 })
  $('pow-state').textContent = texts.done
  card.dataset.state = 'done'
  $('pow-again').disabled = false
}

$('pow-again').addEventListener('click', async () => {
  await solvePow()
  $('pow-again').focus({ preventScroll: true })
})
onView($('pow'), solvePow)
