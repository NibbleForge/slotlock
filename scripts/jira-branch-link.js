'use strict';

const { execFileSync } = require('node:child_process');

const SKIPPED = new Set(['dev', 'main']);

function ownerRepoFromRemote(remoteUrl) {
  const m = String(remoteUrl || '').trim().match(/github\.com[:/]([^/]+)\/([^/]+?)(?:\.git)?$/);
  if (!m) throw new Error('unable to parse owner/repo from remote URL');
  return { owner: m[1], repo: m[2] };
}

function hasKey(branch) {
  return /SLK-[0-9]+/.test(String(branch || ''));
}

function isSkipped(branch) {
  if (branch === 'dev' || branch === 'main') return true;
  if (branch.startsWith('dependabot/')) return true;
  if (!hasKey(branch)) return true;
  return false;
}

async function linkBranch(branch, options) {
  options = options || {};
  if (isSkipped(branch)) return null;

  const baseUrl = (options.baseUrl != null ? options.baseUrl : process.env.JIRA_BASE_URL);
  const email = (options.email != null ? options.email : process.env.JIRA_EMAIL);
  const token = (options.token != null ? options.token : process.env.JIRA_API_TOKEN);
  if (!baseUrl || !email || !token) {
    return 'notice: missing Jira credentials';
  }

  let remoteUrl = options.remoteUrl;
  if (remoteUrl == null) {
    try {
      remoteUrl = execFileSync('git', ['remote', 'get-url', 'origin'], { encoding: 'utf8' }).trim();
    } catch (e) {
      return 'notice: unable to read git remote';
    }
  }

  let ownerRepo;
  try {
    ownerRepo = ownerRepoFromRemote(remoteUrl);
  } catch (e) {
    return 'notice: unable to parse git remote';
  }

  const keyMatch = String(branch).match(/SLK-[0-9]+/);
  const key = keyMatch ? keyMatch[0] : null;
  if (!key) return null;

  const url = `${baseUrl.replace(/\/$/, '')}/rest/api/3/issue/${key}/remotelink`;
  const body = {
    globalId: `github-branch:${ownerRepo.owner}/${ownerRepo.repo}:${branch}`,
    object: {
      url: `https://github.com/${ownerRepo.owner}/${ownerRepo.repo}/tree/${branch}`,
      title: `Branch: ${branch}`,
    },
  };

  const fetchImpl = options.fetch || globalThis.fetch;
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 5000);
  if (typeof timer.unref === 'function') timer.unref();
  try {
    const res = await fetchImpl(url, {
      method: 'POST',
      headers: {
        'Authorization': 'Basic ' + Buffer.from(`${email}:${token}`).toString('base64'),
        'Content-Type': 'application/json',
      },
      body: JSON.stringify(body),
      signal: controller.signal,
    });
    if (!res || !res.ok) {
      const status = res ? res.status : 0;
      return `notice: Jira link failed (${status})`;
    }
    return null;
  } catch (e) {
    return 'notice: Jira link failed (network)';
  } finally {
    clearTimeout(timer);
  }
}

if (require.main === module) {
  (async () => {
    const branch = process.argv[2];
    if (!branch) process.exit(0);
    let remoteUrl;
    try {
      remoteUrl = execFileSync('git', ['remote', 'get-url', 'origin'], { encoding: 'utf8' }).trim();
    } catch (e) {
      remoteUrl = undefined;
    }
    const notice = await linkBranch(branch, { remoteUrl });
    if (notice) process.stderr.write(notice + '\n');
    process.exit(0);
  })();
}

module.exports = { ownerRepoFromRemote, hasKey, linkBranch };
