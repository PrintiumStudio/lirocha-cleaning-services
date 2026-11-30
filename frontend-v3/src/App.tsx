import {useState} from 'react';
import Estimator from './estimator/Estimator';
import type {Snapshot} from './estimator/quote';
import {ThemeProvider} from 'styled-components';
import {brand} from './theme';
import Header from './components/Header';
import Carousel from './components/Carousel';
import {Hero,Services,About,ServiceAreas,Footer} from './components/Sections';
import QuoteForm from './components/QuoteForm';
export default function App(){const [estimate,setEstimate]=useState<Snapshot|null>(null);return <ThemeProvider theme={brand}><Header/><main id="home"><Carousel/><Hero/><Services/><About/><ServiceAreas/><Estimator onQuote={setEstimate}/><QuoteForm estimate={estimate} onEstimateCleared={()=>setEstimate(null)}/></main><Footer/></ThemeProvider>;}
