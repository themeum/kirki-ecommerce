import { createCoverageReport, isCoverageEnabled } from './helpers/coverage';

const globalSetup = async (): Promise<void> => {
  if (!isCoverageEnabled()) {
    return;
  }

  const mcr = createCoverageReport();
  mcr.cleanCache();
};

export default globalSetup;
