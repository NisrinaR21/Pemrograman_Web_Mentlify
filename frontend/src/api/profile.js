import { api } from './client.js';

export function getMe() {
  return api('/api/me');
}

export function listTopics() {
  return api('/api/topics', { auth: false });
}

export function syncMyTopics(topicIds) {
  return api('/api/me/topics', { method: 'PUT', body: { topic_ids: topicIds } });
}

export function updateMenteeProfile(payload) {
  return api('/api/mentee/profile', { method: 'PUT', body: payload });
}

export function updateMentorProfile(payload) {
  return api('/api/mentor/profile', { method: 'PUT', body: payload });
}
