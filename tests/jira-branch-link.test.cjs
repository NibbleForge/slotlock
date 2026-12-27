const assert = require('node:assert/strict');
const { test } = require('node:test');
const { ownerRepoFromRemote, hasKey, linkBranch } = require('../scripts/jira-branch-link.cjs');

process.env.JIRA_BASE_URL = process.env.JIRA_BASE_URL || 'https://jira.example.com';
process.env.JIRA_EMAIL = process.env.JIRA_EMAIL || 'test@example.com';
process.env.JIRA_API_TOKEN = process.env.JIRA_API_TOKEN || 'test-token';

function makeFetch(status, body) {
  return async () => ({
    ok: status >= 200 && status < 300,
    status,
    text: async () => body || '',
  });
}

test('ownerRepoFromRemote parses SSH and HTTPS remote URLs', () => {
  assert.deepEqual(ownerRepoFromRemote('git@github.com:slotlock/slotlock.git'),
    { owner: 'slotlock', repo: 'slotlock' });
  assert.deepEqual(ownerRepoFromRemote('https://github.com/slotlock/slotlock.git'),
    { owner: 'slotlock', repo: 'slotlock' });
  assert.deepEqual(ownerRepoFromRemote('git@github.com:slotlock/slotlock'),
    { owner: 'slotlock', repo: 'slotlock' });
  assert.deepEqual(ownerRepoFromRemote('https://github.com/slotlock/slotlock'),
    { owner: 'slotlock', repo: 'slotlock' });
});

test('hasKey returns true only for branches with an SLK key', () => {
  assert.equal(hasKey('dev'), false);
  assert.equal(hasKey('main'), false);
  assert.equal(hasKey('staging'), false);
  assert.equal(hasKey('dependabot/npm/react-18.3.0'), false);
  assert.equal(hasKey('kryss/SLK-36/husky-jira-branch-link'), true);
  assert.equal(hasKey('kryss/docs/update-readme'), false);
});

test('linkBranch returns null and makes no Jira call for skipped branches', async () => {
  let called = false;
  const fetch = async () => { called = true; return { ok: true, status: 200, text: async () => '' }; };
  for (const branch of ['dev', 'main', 'dependabot/npm/react-18.3.0', 'kryss/docs/update-readme']) {
    const notice = await linkBranch(branch, { fetch, remoteUrl: 'git@github.com:slotlock/slotlock.git' });
    assert.equal(notice, null, branch);
  }
  assert.equal(called, false);
});

test('linkBranch posts the correct remote link body', async () => {
  let capturedBody;
  const fetch = async (url, opts) => {
    capturedBody = JSON.parse(opts.body);
    return { ok: true, status: 200, text: async () => '' };
  };
  const notice = await linkBranch('kryss/SLK-36/husky-jira-branch-link', { fetch, remoteUrl: 'git@github.com:slotlock/slotlock.git' });
  assert.equal(notice, null);
  assert.equal(capturedBody.globalId, 'github-branch:slotlock/slotlock:kryss/SLK-36/husky-jira-branch-link');
  assert.equal(capturedBody.object.url, 'https://github.com/slotlock/slotlock/tree/kryss/SLK-36/husky-jira-branch-link');
  assert.equal(capturedBody.object.title, 'Branch: kryss/SLK-36/husky-jira-branch-link');
});

test('linkBranch prints one notice and exits 0 when Jira returns 401', async () => {
  const fetch = makeFetch(401, 'unauthorized');
  const notice = await linkBranch('kryss/SLK-36/husky-jira-branch-link', { fetch, remoteUrl: 'git@github.com:slotlock/slotlock.git' });
  assert.match(notice, /notice/i);
  assert.doesNotMatch(notice, /test-token/);
  assert.doesNotMatch(notice, /Authorization/);
});

test('linkBranch prints one notice and exits 0 when Jira returns 404', async () => {
  const fetch = makeFetch(404, 'not found');
  const notice = await linkBranch('kryss/SLK-9999/test', { fetch, remoteUrl: 'git@github.com:slotlock/slotlock.git' });
  assert.match(notice, /notice/i);
});

test('linkBranch prints one notice and exits 0 when the network is down', async () => {
  const fetch = async () => { throw new Error('ECONNREFUSED'); };
  const notice = await linkBranch('kryss/SLK-36/husky-jira-branch-link', { fetch, remoteUrl: 'git@github.com:slotlock/slotlock.git' });
  assert.match(notice, /notice/i);
});

test('linkBranch never prints the token or Authorization header in any notice', async () => {
  for (const status of [401, 404, 500]) {
    const fetch = makeFetch(status, 'error');
    const notice = await linkBranch('kryss/SLK-36/husky-jira-branch-link', { fetch, remoteUrl: 'git@github.com:slotlock/slotlock.git' });
    assert.doesNotMatch(notice, /JIRA_API_TOKEN/);
    assert.doesNotMatch(notice, /Authorization/);
  }
  const fetch = async () => { throw new Error('ECONNREFUSED'); };
  const notice = await linkBranch('kryss/SLK-36/husky-jira-branch-link', { fetch, remoteUrl: 'git@github.com:slotlock/slotlock.git' });
  assert.doesNotMatch(notice, /JIRA_API_TOKEN/);
  assert.doesNotMatch(notice, /Authorization/);
});
