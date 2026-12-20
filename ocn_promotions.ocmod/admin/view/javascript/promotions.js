(() => {
  'use strict'

  const form = document.querySelector('#promotions-editor form')
  if (!form) return
  const search = form.querySelector('[data-search]')
  const results = form.querySelector('#promo-results')
  const products = form.querySelector('[data-products]')
  const count = form.querySelector('[data-count]')
  const reset = form.querySelector('[data-settings-reset]')
  const message = form.querySelector('[data-message]')
  const unsaved = form.querySelector('[data-unsaved]')
  const snapshot = () => new URLSearchParams(new FormData(form)).toString()
  const saved = snapshot()
  let leaving = false
  let busy = false

  function changes() {
    unsaved.hidden = snapshot() === saved
  }

  form.addEventListener('shown.bs.tab', () => {
    for (const panel of form.querySelectorAll('[data-settings-history],[data-settings-backups]')) {
      panel.hidden = !panel.classList.contains('active')
    }
  })
  form.addEventListener('input', changes)
  form.addEventListener('change', changes)
  new MutationObserver(changes).observe(form.querySelector('#promo-thumb'), { attributes: true, attributeFilter: ['src'] })
  form.addEventListener('ocn:settings-reload', () => { leaving = true })
  window.addEventListener('beforeunload', event => {
    if (leaving || snapshot() === saved) return
    event.preventDefault()
    event.returnValue = ''
  })
  reset.addEventListener('click', () => {
    if (!busy && confirm(reset.dataset.confirm)) {
      leaving = true
      location.reload()
    }
  })
  form.querySelector('[data-cancel]').addEventListener('click', event => {
    if (busy || (snapshot() !== saved && !confirm(form.dataset.discard))) event.preventDefault()
    else leaving = true
  })

  function update() {
    count.textContent = products.children.length
    for (const item of products.children) {
      if (!item.querySelector('.btn-group')) {
        item.append(form.querySelector('[data-tools]').content.cloneNode(true))
        item.draggable = true
      }
      item.querySelector('[data-action="up"]').disabled = !item.previousElementSibling
      item.querySelector('[data-action="down"]').disabled = !item.nextElementSibling
    }
    changes()
  }

  products.addEventListener('click', event => {
    const button = event.target.closest('[data-action]')
    if (!button) return
    const item = button.closest('[data-product]')
    const previous = item.previousElementSibling
    const next = item.nextElementSibling
    const action = button.dataset.action
    if (action === 'up' && previous) previous.before(item)
    if (action === 'down' && next) next.after(item)
    if (action === 'remove') item.remove()
    update()
    if (action === 'remove') ((next || previous)?.querySelector('[data-action="remove"]') || search).focus()
    else (button.disabled ? item.querySelector('button:not(:disabled)') : button).focus()
  })

  let moving
  products.addEventListener('dragstart', event => {
    moving = event.target.closest('[data-product]')
    if (!moving) return
    event.dataTransfer.setData('text/plain', moving.querySelector('input').value)
    event.dataTransfer.effectAllowed = 'move'
    moving.classList.add('is-moving')
  })
  products.addEventListener('dragover', event => {
    if (!moving) return
    event.preventDefault()
    const target = event.target.closest('[data-product]')
    if (!target || moving === target) return
    const box = target.getBoundingClientRect()
    if (event.clientY < box.top + box.height / 2) target.before(moving)
    else target.after(moving)
  })
  products.addEventListener('drop', event => event.preventDefault())
  products.addEventListener('dragend', () => {
    moving?.classList.remove('is-moving')
    moving = null
    update()
  })
  update()

  function addProduct(product) {
    if (products.children.length >= 100) {
      results.textContent = form.dataset.limit
      return
    }
    const item = document.createElement('li')
    item.dataset.product = ''
    const id = document.createElement('input')
    id.type = 'hidden'
    id.name = 'product_ids[]'
    id.value = product.product_id
    const name = document.createElement('span')
    name.dataset.name = ''
    name.textContent = product.name
    const note = document.createElement('small')
    note.textContent = '#' + product.product_id + ' ' + product.model
    item.append(id, name, note)
    products.append(item)
    search.value = ''
    results.replaceChildren()
    search.focus()
    update()
  }

  let timer
  let request
  search.addEventListener('input', () => {
    clearTimeout(timer)
    request?.abort()
    results.replaceChildren()
    const query = search.value.trim()
    if (!query) return
    timer = setTimeout(async () => {
      const url = new URL(form.dataset.autocomplete, location.href)
      url.searchParams.set('filter_name', query)
      url.searchParams.set('limit', 15)
      request = new AbortController()
      const { signal } = request
      results.textContent = form.dataset.loading
      try {
        const response = await fetch(url, { signal })
        const data = await response.json()
        if (signal.aborted) return
        if (!response.ok || !Array.isArray(data)) throw new Error()
        results.replaceChildren()
        const selected = new Set(new FormData(form).getAll('product_ids[]'))
        for (const product of data) {
          if (selected.has(String(product.product_id))) continue
          const button = document.createElement('button')
          button.type = 'button'
          button.className = 'list-group-item list-group-item-action'
          button.textContent = '+ ' + product.name + ' · ' + product.model + ' · #' + product.product_id
          button.addEventListener('click', () => addProduct(product))
          results.append(button)
        }
        if (!results.childElementCount) results.textContent = form.dataset.empty
      } catch {
        if (!signal.aborted) results.textContent = form.dataset.request
      }
    }, 220)
  })
  search.addEventListener('keydown', event => {
    if (event.key === 'Enter' || event.key === 'ArrowDown') {
      event.preventDefault()
      results.querySelector('button')?.focus()
    }
  })

  function errors(data) {
    const messages = [...new Set(Object.values(data))]
    message.textContent = messages.join(' ')
    message.hidden = false
    let first
    for (const key of Object.keys(data)) {
      const field = key === 'product_ids' ? search : key === 'image' ? form.querySelector('[data-oc-toggle="image"]') : form.elements.namedItem(key)
      if (!(field instanceof HTMLElement)) continue
      field.classList.add('is-invalid')
      field.setAttribute('aria-invalid', 'true')
      first ||= field
    }
    if (first) form.querySelector('[aria-controls="' + first.closest('.tab-pane').id + '"]').click()
    ;(first || message).focus()
  }

  form.addEventListener('submit', async event => {
    event.preventDefault()
    if (busy) return
    busy = true
    message.hidden = true
    for (const field of form.querySelectorAll('.is-invalid')) {
      field.classList.remove('is-invalid')
      field.removeAttribute('aria-invalid')
    }
    const data = new FormData(form)
    if (event.submitter?.name === 'close') data.set('close', '1')
    form.setAttribute('aria-busy', 'true')
    try {
      const response = await fetch(form.action, { method: 'POST', body: data, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      const json = await response.json()
      if (json.error) return errors(json.error)
      if (!response.ok || !json.success || !json.redirect) throw new Error()
      leaving = true
      location.assign(json.redirect)
    } catch {
      errors({ warning: form.dataset.request })
    } finally {
      busy = false
      form.removeAttribute('aria-busy')
    }
  })
})()
