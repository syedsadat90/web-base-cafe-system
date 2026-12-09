'use strict';

const assistantPanel = document.querySelector('#assistant-panel');
const assistantWidget = document.querySelector('.assistant-widget');
const assistantToggle = document.querySelector('#assistant-toggle');
const assistantClose = document.querySelector('.assistant-close');
const assistantNewChat = document.querySelector('#assistant-new-chat');
const assistantMessages = document.querySelector('#assistant-messages');
const assistantForm = document.querySelector('#assistant-form');
const assistantInput = document.querySelector('#assistant-input');
const assistantSend = assistantForm.querySelector('button[type="submit"]');
const assistantSuggestions = Array.from(document.querySelectorAll('[data-assistant-prompt]'));
const assistantCsrfToken = assistantForm.querySelector('[name="csrf_token"]').value;

const conversation = [];
const maximumConversationMessages = 10;

function addAssistantMessage(content, role, isError = false, isThinking = false) {
    const row = document.createElement('div');
    row.className = `assistant-message-row assistant-message-row-${role}`;

    if (role === 'bot') {
        const avatar = document.createElement('span');
        avatar.className = 'assistant-avatar';
        avatar.setAttribute('aria-hidden', 'true');
        avatar.textContent = '✦';
        row.append(avatar);
    }

    const message = document.createElement('p');
    message.className = `assistant-message assistant-message-${role}`;
    if (isError) message.classList.add('assistant-message-error');
    if (isThinking) {
        message.classList.add('assistant-message-thinking');
        message.setAttribute('role', 'status');
        const status = document.createElement('span');
        status.className = 'sr-only';
        status.textContent = 'Assistant is thinking';
        message.append(status);
        for (let index = 0; index < 3; index += 1) {
            const dot = document.createElement('span');
            dot.className = 'assistant-typing-dot';
            dot.setAttribute('aria-hidden', 'true');
            message.append(dot);
        }
    } else {
        message.textContent = content;
    }

    row.append(message);
    assistantMessages.append(row);
    assistantMessages.scrollTop = assistantMessages.scrollHeight;
    return row;
}

function setAssistantOpen(isOpen) {
    assistantPanel.hidden = !isOpen;
    assistantWidget.classList.toggle('is-open', isOpen);
    assistantToggle.setAttribute('aria-expanded', String(isOpen));
    if (isOpen) assistantInput.focus();
}

function startNewConversation() {
    if (assistantSend.disabled) return;
    conversation.length = 0;
    assistantMessages.replaceChildren();
    assistantPanel.classList.remove('has-conversation');
    assistantInput.value = '';
    addAssistantMessage(
        'Hi there! Tell me what you’re in the mood for, or ask me about ordering and reservations.',
        'bot',
    );
    assistantInput.focus();
}

assistantToggle.addEventListener('click', () => {
    setAssistantOpen(assistantPanel.hidden);
});

assistantNewChat.addEventListener('click', startNewConversation);

for (const suggestion of assistantSuggestions) {
    suggestion.addEventListener('click', () => {
        assistantInput.value = suggestion.dataset.assistantPrompt;
        assistantForm.requestSubmit();
    });
}

assistantClose.addEventListener('click', () => {
    setAssistantOpen(false);
    assistantToggle.focus();
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !assistantPanel.hidden) {
        setAssistantOpen(false);
        assistantToggle.focus();
    }
});

assistantForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const content = assistantInput.value.trim();
    if (content === '' || assistantSend.disabled) return;

    conversation.push({ role: 'user', content });
    const messages = conversation.slice(-maximumConversationMessages);
    const userMessage = addAssistantMessage(content, 'user');
    assistantPanel.classList.add('has-conversation');
    assistantInput.value = '';
    assistantSend.disabled = true;
    assistantNewChat.disabled = true;
    assistantInput.disabled = true;
    for (const suggestion of assistantSuggestions) suggestion.disabled = true;
    assistantPanel.setAttribute('aria-busy', 'true');
    const thinkingMessage = addAssistantMessage('', 'bot', false, true);

    try {
        const response = await fetch('actions/assistant-chat.php', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                csrf_token: assistantCsrfToken,
                messages,
            }),
        });
        const result = await response.json();
        thinkingMessage.remove();

        if (!response.ok || typeof result.reply !== 'string') {
            addAssistantMessage(result.error || 'I could not answer right now. Please try again.', 'bot', true);
            conversation.pop();
            userMessage.remove();
            assistantInput.value = content;
            return;
        }

        conversation.push({ role: 'assistant', content: result.reply });
        if (conversation.length > maximumConversationMessages) {
            conversation.splice(0, conversation.length - maximumConversationMessages);
        }
        addAssistantMessage(result.reply, 'bot');
    } catch {
        thinkingMessage.remove();
        addAssistantMessage('I could not connect right now. Please try again in a moment.', 'bot', true);
        conversation.pop();
        userMessage.remove();
        assistantInput.value = content;
    } finally {
        assistantSend.disabled = false;
        assistantNewChat.disabled = false;
        assistantInput.disabled = false;
        for (const suggestion of assistantSuggestions) suggestion.disabled = false;
        assistantPanel.removeAttribute('aria-busy');
        assistantInput.focus();
    }
});
