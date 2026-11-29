import {ThemeProvider} from 'styled-components';
import {brand} from './theme';
import Header from './components/Header';
import Carousel from './components/Carousel';
import {Hero,Services,About,ServiceAreas,Footer} from './components/Sections';
import QuoteForm from './components/QuoteForm';
export default function App(){return <ThemeProvider theme={brand}><Header/><main id="home"><Carousel/><Hero/><Services/><About/><ServiceAreas/><QuoteForm/></main><Footer/></ThemeProvider>;}
