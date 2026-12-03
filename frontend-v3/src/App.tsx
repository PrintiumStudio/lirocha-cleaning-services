import {useState} from 'react';
import {ThemeProvider} from 'styled-components';
import {brand} from './theme';
import Header from './components/Header';
import Carousel from './components/Carousel';
import {Hero,Services,About,ServiceAreas,Footer} from './components/Sections';
import Estimator from './estimator/Estimator';
import type {Snapshot} from './estimator/quote';
import QuoteForm from './components/QuoteForm';
import './premium-home.css';

export default function App() {
 const [estimate,setEstimate]=useState<Snapshot|null>(null);
 return <ThemeProvider theme={brand}>
  <div className="lr-site">
   <Header/>
   <main id="home">
    <Hero/>
    <Estimator onQuote={setEstimate}/>
    <Services/>
    <Carousel/>
    <About/>
    <ServiceAreas/>
    <QuoteForm estimate={estimate} onEstimateCleared={()=>setEstimate(null)}/>
   </main>
   <Footer/>
  </div>
 </ThemeProvider>;
}
