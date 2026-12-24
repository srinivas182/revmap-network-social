import { expect, it } from 'vitest';
import { deviceName } from './passkey';

it.each([['Mozilla/5.0 (iPhone; CPU iPhone OS 19_0)', 'iPhone'], ['Mozilla/5.0 (Macintosh; Intel Mac OS X)', 'Mac'], ['Mozilla/5.0 (Linux; Android 16)', 'Android'], ['something else', 'My device']])('names %s', (agent, name) => {
    expect(deviceName(agent)).toBe(name);
});
