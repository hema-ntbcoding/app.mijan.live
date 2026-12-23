import './bootstrap';

import dayjs from 'dayjs';
import utc from 'dayjs/plugin/utc';
import timezone from 'dayjs/plugin/timezone';
import relativeTime from 'dayjs/plugin/relativeTime';
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import './components/theme-toggle';
import './components/popup';
import './components/loader';
import './components/responsive-layout';
import './components/date-picker';
import './components/currency-switcher';
import './components/pdf-exporter';

dayjs.extend(utc);
dayjs.extend(timezone);
dayjs.extend(relativeTime);

window.dayjs = dayjs;
window.Alpine = Alpine;
window.Livewire = Livewire;

Livewire.start();
