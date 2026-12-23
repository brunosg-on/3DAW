const form = document.querySelector('#calculator-form');
const button = document.querySelector('#calculate-button');
const resultValue = document.querySelector('#result-value');
const resultStatus = document.querySelector('#result-status');

form.addEventListener('submit', async (event) => {
  event.preventDefault();

  const requestData = {
    left: Number(form.elements.left.value),
    right: Number(form.elements.right.value),
    operation: form.elements.operation.value,
  };

  button.disabled = true;
  button.setAttribute('aria-busy', 'true');
  resultStatus.textContent = 'Enviando dados ao PHP…';
  resultValue.classList.remove('is-error');

  try {
    const response = await fetch('/api/calculate.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify(requestData),
    });
    const data = await response.json();

    if (!response.ok || !data.ok) {
      resultValue.textContent = '—';
      resultValue.classList.add('is-error');
      resultStatus.textContent = data.error?.message ?? 'Não foi possível concluir o cálculo.';
      return;
    }

    resultValue.textContent = data.result;
    resultStatus.textContent = 'Resultado recebido do PHP.';
    resultValue.classList.remove('is-error');
    resultValue.classList.add('is-updated');
    window.setTimeout(() => resultValue.classList.remove('is-updated'), 420);
  } catch {
    resultValue.textContent = '—';
    resultValue.classList.add('is-error');
    resultStatus.textContent = 'Não foi possível conectar ao backend PHP. Tente novamente.';
  } finally {
    button.disabled = false;
    button.removeAttribute('aria-busy');
  }
});
