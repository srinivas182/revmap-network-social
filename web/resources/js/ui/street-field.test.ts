import { expect, it } from 'vitest';
import { tidyStreet } from './street-field';

it('only the name of the street stays', () => {
    expect(tidyStreet('Bay Road')).toEqual({ street: 'Bay Road' });
    expect(tidyStreet('12 Bay Road')).toEqual({ street: 'Bay Road', street_number: '12' });
    expect(tidyStreet('2/12a Bay Road, Geelong VIC 3220')).toEqual({ street: 'Bay Road', street_number: '12a', unit: '2' });
    expect(tidyStreet('12 - 14 Bay Road Geelong VIC 3220', 'Geelong')).toEqual({ street: 'Bay Road', street_number: '12-14' });
    expect(tidyStreet('Geelong Road', 'Geelong')).toEqual({ street: 'Geelong Road' });
    expect(tidyStreet('1st Avenue')).toEqual({ street: '1st Avenue' });
});
